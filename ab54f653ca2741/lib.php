<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';
const DATA_DIR = __DIR__ . '/' . P_DATA;
const CERT_DIR = __DIR__ . '/' . P_UPLOADS;
const CV_PATH = DATA_DIR . '/cv_latest.pdf';   // nombre fijo: reemplazar = sobrescribir
const CV_DOWNLOAD_NAME = 'CV-Brandon-Mendez.pdf';
const MAX_UPLOAD = 4 * 1024 * 1024;

function e($s): string { return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function cut(string $s, int $n): string { return function_exists('mb_substr') ? mb_substr($s, 0, $n) : substr($s, 0, $n); }
function new_id(): string { return bin2hex(random_bytes(6)); }

// ---------- Carpetas protegidas ----------
function ensure_dirs(): void {
    $deny = "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nOrder deny,allow\nDeny from all\n</IfModule>\n";
    $noPhp = "<FilesMatch \"\\.(php|phtml|phar)$\">\n$deny</FilesMatch>\n<IfModule mod_headers.c>\nHeader set Cache-Control \"public, max-age=31536000, immutable\"\n</IfModule>\n";
    foreach ([[DATA_DIR, $deny], [CERT_DIR, $noPhp]] as [$dir, $rules]) {
        if (!is_dir($dir)) mkdir($dir, 0755, true);
        $ht = "$dir/.htaccess";
        if (!is_file($ht) || (strpos($rules, 'max-age') !== false && strpos((string)file_get_contents($ht), 'max-age') === false)) file_put_contents($ht, $rules);
        if (!is_file("$dir/index.html")) file_put_contents("$dir/index.html", '');
    }
}

// ---------- JSON (almacenamiento) ----------
function load_json(string $name, $default) {
    $f = DATA_DIR . "/$name.json";
    if (!is_file($f)) return $default;
    $d = json_decode((string)file_get_contents($f), true);
    return $d === null ? $default : $d;
}
function save_json(string $name, $data): void {
    ensure_dirs();
    $f = DATA_DIR . "/$name.json";
    $tmp = $f . '.' . bin2hex(random_bytes(4)) . '.tmp';
    $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($json === false || file_put_contents($tmp, $json, LOCK_EX) === false) throw new RuntimeException('No se pudo guardar. Revisa los permisos de la carpeta data/.');
    rename($tmp, $f);
    if ($name !== 'attempts') bump_version();
}

// ---------- Sesión, CSRF, auth ----------
function start_session(): void {
    if (session_status() === PHP_SESSION_ACTIVE) return;
    session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax', 'secure' => !empty($_SERVER['HTTPS'])]);
    session_name('pf_sess');
    session_start();
}
function admin_account(): ?array { return load_json('admin', null); }
function is_admin(): bool { start_session(); return !empty($_SESSION['admin']); }
/** Responde como una página inexistente (no revela que aquí hay un panel). */
function not_found(): void {
    http_response_code(404);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><html><head><title>404 Not Found</title></head><body><h1>Not Found</h1><p>The requested URL was not found on this server.</p></body></html>';
    exit;
}
function require_admin(): void { if (!is_admin()) not_found(); }
function csrf_token(): string { start_session(); if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32)); return $_SESSION['csrf']; }
function csrf_field(): string { return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">'; }
function csrf_check(): void {
    start_session();
    if (!hash_equals($_SESSION['csrf'] ?? '', (string)($_POST['csrf'] ?? ''))) { http_response_code(419); exit('La sesión expiró. Recarga la página e inténtalo de nuevo.'); }
}
function flash(string $msg, string $type = 'ok'): void { start_session(); $_SESSION['flash'] = [$type, $msg]; }
function take_flash(): ?array { start_session(); $f = $_SESSION['flash'] ?? null; unset($_SESSION['flash']); return $f; }

// Límite de intentos de login: 5 fallos por IP cada 15 minutos
function login_blocked(): bool {
    $a = load_json('attempts', []); $ip = $_SERVER['REMOTE_ADDR'] ?? '?'; $now = time();
    $recent = fn(array $ts) => count(array_filter($ts, fn($t) => $t > $now - 900));
    $total = 0; foreach ($a as $ts) $total += $recent($ts);
    return $recent($a[$ip] ?? []) >= 5 || $total >= 30;   // por IP y global (frena ataques distribuidos)
}
function login_failed(): void {
    $a = load_json('attempts', []); $ip = $_SERVER['REMOTE_ADDR'] ?? '?'; $now = time();
    foreach ($a as $k => $ts) { $a[$k] = array_values(array_filter($ts, fn($t) => $t > $now - 900)); if (!$a[$k]) unset($a[$k]); }
    $a[$ip][] = $now;
    save_json('attempts', $a);
}

// ---------- Archivos subidos ----------
function sniff_mime(string $b): ?string {
    if (strncmp($b, '%PDF-', 5) === 0) return 'application/pdf';
    if (strncmp($b, "\x89PNG\r\n\x1a\n", 8) === 0) return 'image/png';
    if (strncmp($b, "\xff\xd8\xff", 3) === 0) return 'image/jpeg';
    if (strncmp($b, 'RIFF', 4) === 0 && substr($b, 8, 4) === 'WEBP') return 'image/webp';
    return null;
}
/** Valida por contenido real (no por extensión ni por el tipo que declara el navegador). */
function check_upload(?array $f, array $allowed): string {
    $err = $f['error'] ?? UPLOAD_ERR_NO_FILE;
    if (!$f || $err === UPLOAD_ERR_NO_FILE) throw new RuntimeException('Selecciona un archivo.');
    if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE) throw new RuntimeException('El archivo supera el límite de subida del servidor (revisa upload_max_filesize en tu hosting).');
    if ($err !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) throw new RuntimeException('No se pudo subir el archivo. Inténtalo de nuevo.');
    if ($f['size'] > MAX_UPLOAD) throw new RuntimeException('El archivo supera los 4 MB.');
    $mime = sniff_mime((string)file_get_contents($f['tmp_name'], false, null, 0, 16));
    if ($mime === null || !in_array($mime, $allowed, true)) throw new RuntimeException('Tipo de archivo no permitido.');
    return $mime;
}

// ---------- Formato ----------
function fmt_date(?string $v): string {
    if (!$v) return '';
    $m = ['ene','feb','mar','abr','may','jun','jul','ago','sep','oct','nov','dic'];
    $p = explode('-', $v);
    return isset($p[1]) ? ($m[(int)$p[1] - 1] ?? '') . ' ' . $p[0] : $p[0];
}
function fmt_period(string $s, ?string $e): string { return fmt_date($s) . ' – ' . ($e ? fmt_date($e) : 'actualidad'); }

// ---------- Contenido inicial (editable desde el panel) ----------
function default_home(): array {
    return ['name' => 'Brandon Méndez',
        'headline' => 'Data Engineer; Freelancer; Web Designer', 'header_name' => '', 'footer_name' => '',
        'subheadline' => 'Data Engineer en Toluca. Trabajo con AWS, Scala y Python para que los datos de BBVA México y Perú lleguen completos, a tiempo y listos para usarse.',
        'highlights' => ['Ingesta y almacenamiento en AWS S3', 'Transformación con Scala y Python', 'Orquestación con Control-M'],
        'cta_label' => 'Ver proyectos', 'cta_href' => '#projects'];
}
function default_about(): array {
    return ['bio' => 'Soy Ingeniero en Sistemas Computacionales y Data Engineer. Desde 2023 trabajo como consultor externo en Softtek México para el sector financiero, asignado a BBVA México y BBVA Perú.',
        'skills' => [
            ['group' => 'Plataforma de datos', 'items' => ['AWS S3', 'ADA Console', 'DataX', 'Datio']],
            ['group' => 'Lenguajes', 'items' => ['Scala', 'Python', 'SQL']],
            ['group' => 'Orquestación', 'items' => ['Control-M']],
            ['group' => 'Idiomas', 'items' => ['Inglés B1', 'Francés A2']]],
        'chapters' => [
            ['title' => 'Qué hago', 'text' => 'Diseño, construyo y mantengo procesos de datos para entidades financieras. [Edita este texto desde el panel.]'],
            ['title' => 'Cómo trabajo', 'text' => '[Describe aquí tu forma de trabajar: validaciones, monitoreo, documentación.]'],
            ['title' => 'Qué busco', 'text' => '[Cuenta qué tipo de proyectos o equipos te interesan.]']]];
}
function default_projects(): array {
    $mk = fn($t, $s, $c, $tags, $o) => ['id' => 'a0000000000' . $o, 'title' => $t, 'summary' => $s, 'description' => 'Reemplaza este proyecto de ejemplo con uno real desde el panel.', 'category' => $c, 'tags' => $tags, 'image' => null, 'demo' => null, 'repo' => null, 'order' => $o, 'published' => true];
    return [$mk('[Ejemplo] Pipeline de ingesta batch', 'Proyecto de muestra: ingesta diaria con validaciones de calidad.', 'Datos', ['Scala', 'AWS S3', 'Control-M'], 0),
            $mk('[Ejemplo] Sitio personal', 'Proyecto de muestra de desarrollo web.', 'Web', ['PHP', 'JavaScript'], 1)];
}
function default_experience(): array {
    return [['id' => 'b00000000001', 'kind' => 'work', 'role' => 'Data Engineer (consultor externo)', 'org' => 'Softtek México', 'location' => null, 'start' => '2023-05', 'end' => null, 'description' => 'Proyectos de datos para el sector financiero, asignado a BBVA México y BBVA Perú. Stack: AWS S3, ADA Console, DataX, Datio, Scala, Python, SQL y Control-M.', 'order' => 0],
            ['id' => 'b00000000002', 'kind' => 'education', 'role' => 'Ingeniería en Sistemas Computacionales', 'org' => 'UTC Plantel Toluca', 'location' => null, 'start' => '2019', 'end' => '2022', 'description' => '', 'order' => 1]];
}
function sort_by_order(array $l): array { usort($l, fn($a, $b) => ($a['order'] ?? 0) <=> ($b['order'] ?? 0)); return $l; }

// ---------- PDF -> JPG (solo certificados; el CV se queda en PDF) ----------
/** Convierte la primera página de un PDF a JPG. Prueba Imagick y luego Ghostscript. */
function pdf_to_jpeg(string $src, string $dest): void {
    if (class_exists('Imagick')) {
        try {
            $im = new Imagick();
            $im->setResolution(150, 150);
            $im->readImage($src . '[0]');
            $im->setImageBackgroundColor('white');
            $im->setImageAlphaChannel(Imagick::ALPHACHANNEL_REMOVE);
            $im = $im->mergeImageLayers(Imagick::LAYERMETHOD_FLATTEN);
            if ($im->getImageWidth() > 2000) $im->scaleImage(2000, 0);
            $im->setImageFormat('jpeg');
            $im->setImageCompressionQuality(90);
            $im->writeImage($dest);
            $im->clear();
            if (is_file($dest) && filesize($dest) > 0) return;
        } catch (Throwable $t) { /* se intenta con Ghostscript */ }
    }
    $disabled = array_map('trim', explode(',', (string)ini_get('disable_functions')));
    if (function_exists('exec') && !in_array('exec', $disabled, true)) {
        foreach (['gs', '/usr/bin/gs', '/usr/local/bin/gs'] as $gs) {
            $out = []; $code = 1;
            exec(escapeshellarg($gs) . ' -q -dSAFER -dBATCH -dNOPAUSE -dFirstPage=1 -dLastPage=1 -sDEVICE=jpeg -dJPEGQ=90 -r150 -sOutputFile=' . escapeshellarg($dest) . ' ' . escapeshellarg($src) . ' 2>&1', $out, $code);
            if ($code === 0 && is_file($dest) && filesize($dest) > 0) return;
        }
    }
    throw new RuntimeException('Este servidor no puede convertir el PDF a imagen. Vuelve a seleccionar el PDF con JavaScript activado (se convierte en tu navegador) o súbelo ya como imagen.');
}

// ---------- Versión del contenido (caché HTTP: los visitantes recurrentes reciben "304", casi 0 bytes) ----------
function bump_version(): void { ensure_dirs(); file_put_contents(DATA_DIR . '/v.txt', (string)microtime(true), LOCK_EX); }
function content_version(): string { $f = DATA_DIR . '/v.txt'; return is_file($f) ? (string)file_get_contents($f) : '0'; }
function json_out(array $d, int $code = 200): void {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($d, JSON_UNESCAPED_UNICODE);
    exit;
}
function title_from_filename(string $n): string {
    $n = trim((string)preg_replace('/[_\-\s]+/', ' ', pathinfo($n, PATHINFO_FILENAME)));
    return cut($n !== '' ? $n : 'Certificado', 160);
}

// ---------- Certificados en SQLite (consultas paginadas: 10 000+ registros sin cargar todo en memoria) ----------
function db_available(): bool { return extension_loaded('pdo_sqlite'); }
function db(): PDO {
    static $pdo = null;
    if ($pdo) return $pdo;
    if (!db_available()) throw new RuntimeException('Tu hosting no tiene la extensión pdo_sqlite. Actívala en cPanel → "Select PHP Version" → Extensiones.');
    ensure_dirs();
    $pdo = new PDO('sqlite:' . DATA_DIR . '/certs.sqlite', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    $pdo->exec('PRAGMA journal_mode=WAL; PRAGMA synchronous=NORMAL; PRAGMA busy_timeout=5000;');
    $pdo->exec('CREATE TABLE IF NOT EXISTS certs(id INTEGER PRIMARY KEY AUTOINCREMENT, title TEXT NOT NULL, issuer TEXT NOT NULL, date TEXT, file TEXT NOT NULL, thumb TEXT, mime TEXT NOT NULL, created INTEGER NOT NULL)');
    $cols = array_column($pdo->query('PRAGMA table_info(certs)')->fetchAll(), 'name');
    if (!in_array('sort', $cols, true)) {   // una sola vez: orden por fecha de emisión, sin importar cuándo se subió
        $key = "CASE WHEN %s IS NULL OR %s = '' THEN '' WHEN length(%s) = 4 THEN %s || '-00' ELSE %s END";
        $pdo->exec("ALTER TABLE certs ADD COLUMN sort TEXT NOT NULL DEFAULT ''");
        $pdo->exec('UPDATE certs SET sort = ' . str_replace('%s', 'date', $key));
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_certs_sort ON certs(sort DESC, id DESC)');
        $new = str_replace('%s', 'new.date', $key);
        $pdo->exec("CREATE TRIGGER IF NOT EXISTS certs_sort_ai AFTER INSERT ON certs BEGIN UPDATE certs SET sort = $new WHERE id = new.id; END");
        $pdo->exec("CREATE TRIGGER IF NOT EXISTS certs_sort_au AFTER UPDATE OF date ON certs BEGIN UPDATE certs SET sort = $new WHERE id = new.id; END");
    }
    migrate_certs_json($pdo);
    return $pdo;
}
/** Si venías de la versión anterior (certificates.json), importa todo una sola vez. */
function migrate_certs_json(PDO $pdo): void {
    $f = DATA_DIR . '/certificates.json';
    if (!is_file($f) || (int)$pdo->query('SELECT COUNT(*) FROM certs')->fetchColumn() > 0) return;
    $old = json_decode((string)file_get_contents($f), true);
    if (!is_array($old)) return;
    $pdo->beginTransaction();
    $st = $pdo->prepare('INSERT INTO certs(title,issuer,date,file,thumb,mime,created) VALUES(?,?,?,?,NULL,?,?)');
    foreach (array_reverse($old) as $c) $st->execute([(string)$c['title'], (string)$c['issuer'], $c['date'] ?? null, (string)$c['file'], (string)$c['mime'], time()]);
    $pdo->commit();
    rename($f, $f . '.migrado');
}
function cert_insert(string $title, string $issuer, ?string $date, string $file, ?string $thumb, string $mime): void {
    db()->prepare('INSERT INTO certs(title,issuer,date,file,thumb,mime,created) VALUES(?,?,?,?,?,?,?)')->execute([$title, $issuer, $date, $file, $thumb, $mime, time()]);
}
function cert_get(int $id): ?array { $st = db()->prepare('SELECT * FROM certs WHERE id=?'); $st->execute([$id]); $r = $st->fetch(); return $r ?: null; }
function cert_where(string $q): array {
    if ($q === '') return ['', []];
    $esc = "ESCAPE '" . chr(92) . "'";
    $like = '%' . addcslashes($q, '%_' . chr(92)) . '%';
    return ["(title LIKE :q1 $esc OR issuer LIKE :q2 $esc)", [':q1' => $like, ':q2' => $like]];
}
/** Más reciente primero (por fecha de emisión; sin fecha al final). Cursor "fecha.id": costo constante con 10 000+ registros. Devuelve [filas, siguiente|null, total]. */
function certs_page($before, string $q, int $limit): array {
    $pdo = db(); [$w, $args] = cert_where($q);
    $st = $pdo->prepare('SELECT COUNT(*) FROM certs' . ($w ? " WHERE $w" : '')); $st->execute($args);
    $total = (int)$st->fetchColumn();
    $conds = $w ? [$w] : [];
    if (preg_match('/^([0-9-]*)\.(\d+)$/', (string)$before, $m)) {
        $conds[] = '(sort < :cs OR (sort = :cs2 AND id < :ci))';
        $args[':cs'] = $m[1]; $args[':cs2'] = $m[1]; $args[':ci'] = (int)$m[2];
    }
    $st = $pdo->prepare('SELECT * FROM certs' . ($conds ? ' WHERE ' . implode(' AND ', $conds) : '') . ' ORDER BY sort DESC, id DESC LIMIT ' . ($limit + 1));
    $st->execute($args);
    $rows = $st->fetchAll(); $next = null;
    if (count($rows) > $limit) { array_pop($rows); $last = $rows[count($rows) - 1]; $next = $last['sort'] . '.' . $last['id']; }
    return [$rows, $next, $total];
}
/** Paginación por número de página (panel de administración). Devuelve [filas, total]. */
function certs_offset(string $q, int $offset, int $limit): array {
    $pdo = db(); [$w, $args] = cert_where($q);
    $st = $pdo->prepare('SELECT COUNT(*) FROM certs' . ($w ? " WHERE $w" : '')); $st->execute($args);
    $total = (int)$st->fetchColumn();
    $st = $pdo->prepare('SELECT * FROM certs' . ($w ? " WHERE $w" : '') . ' ORDER BY sort DESC, id DESC LIMIT ' . $limit . ' OFFSET ' . max(0, $offset));
    $st->execute($args);
    return [$st->fetchAll(), $total];
}
/** Tarjeta HTML de un certificado: se usa en la página inicial y en la API de "ver más". */
function cert_card_html(array $c): string {
    $meta = $c['issuer'] . (!empty($c['date']) ? ' · ' . fmt_date($c['date']) : '');
    $src = img_url($c['file']);
    $th = !empty($c['thumb']) ? img_url($c['thumb']) : $src;
    $media = $c['mime'] === 'application/pdf' ? '<span aria-hidden="true">PDF</span>' : '<img src="' . e($th) . '" alt="" loading="lazy" decoding="async">';
    return '<li><button class="panel card cert" type="button" data-cert data-src="' . e($src) . '" data-thumb="' . e($th) . '" data-mime="' . e($c['mime']) . '" data-title="' . e($c['title']) . '" data-meta="' . e($meta) . '" aria-label="Ver certificado: ' . e($c['title']) . '">'
        . '<span class="thumb">' . $media . '</span><span class="body"><b>' . e($c['title']) . '</b><span class="muted" style="display:block;font-size:.75rem">' . e($meta) . '</span></span></button></li>';
}
/** Miniatura de 480 px con GD (si el hosting lo tiene). Devuelve el nombre del archivo o null. */
function make_thumb(string $src, string $destBase): ?string {
    if (!function_exists('imagecreatefromstring')) return null;
    $info = @getimagesize($src);
    if (!$info || $info[0] * $info[1] > 24000000) return null;
    $im = @imagecreatefromstring((string)file_get_contents($src));
    if (!$im) return null;
    $w = imagesx($im); $h = imagesy($im); $nw = min(480, $w); $nh = max(1, (int)round($h * $nw / $w));
    $out = imagecreatetruecolor($nw, $nh);
    imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255));
    imagecopyresampled($out, $im, 0, 0, 0, 0, $nw, $nh, $w, $h);
    $webp = function_exists('imagewebp');
    $dest = $destBase . ($webp ? '.webp' : '.jpg');
    $ok = $webp ? imagewebp($out, $dest, 75) : imagejpeg($out, $dest, 78);
    imagedestroy($im); imagedestroy($out);
    return $ok ? basename($dest) : null;
}

// ---------- URLs ----------
/** Prefijo del sitio si no está en la raíz del dominio ('' en la raíz). La raíz es la carpeta que contiene a la carpeta de la app. */
function site_base(): string {
    static $b = null;
    if ($b !== null) return $b;
    $root = str_replace('\\', '/', (string)realpath(dirname(__DIR__)));
    $doc = rtrim(str_replace('\\', '/', (string)realpath((string)($_SERVER['DOCUMENT_ROOT'] ?? ''))), '/');
    return $b = ($doc !== '' && $root !== '' && strpos($root, $doc) === 0) ? (string)substr($root, strlen($doc)) : '';
}
/** URL de un archivo que vive dentro de la carpeta de la app (estilos, CV, API, subidas...). */
function u(string $p): string { return site_base() . '/' . P_APP . '/' . ltrim($p, '/'); }
/** URL pública en la raíz del sitio (/panel, /lgn, /). */
function pub(string $p): string { return site_base() . '/' . ltrim($p, '/'); }

/** Ruta de la petición actual, sin parámetros (por /panel o por el nombre real del archivo). */
function self_url(): string { $p = (string)strtok((string)($_SERVER['REQUEST_URI'] ?? ''), '?'); return $p !== '' ? $p : pub(P_PANEL_URL); }

// ---------- Enlaces limpios: los visitantes nunca ven carpetas ni nombres de archivo internos ----------
/** ¿Se usan las rutas cortas? Solo si P_PRETTY está activo y esta página no se abrió por la ruta real. */
function pretty(): bool { static $p = null; if ($p === null) $p = P_PRETTY && strpos((string)($_SERVER['REQUEST_URI'] ?? ''), P_APP) === false; return $p; }
function img_url(string $file): string { return pretty() ? pub('img/' . $file) : u(P_UPLOADS . '/' . $file); }
function asset_url(string $name): string { return pretty() ? pub('a/' . $name) : u(P_ASSETS . '/' . $name); }
function cv_url(): string { return pretty() ? pub('cv') : u(P_CV); }
function api_url(): string { return pretty() ? pub('lista') : u(P_API); }

// ---------- Titular animado: frases separadas por ";" ----------
function headline_phrases(string $h): array {
    $out = array_values(array_filter(array_map('trim', explode(';', $h)), fn($x) => $x !== ''));
    return $out ?: [''];
}
function headline_save(string $raw): string {
    $ph = array_values(array_filter(array_map('trim', explode(';', $raw)), fn($x) => $x !== ''));
    if (!$ph) throw new RuntimeException('Escribe al menos una frase para el titular.');
    if (count($ph) > 10) throw new RuntimeException('El titular admite máximo 10 frases.');
    foreach ($ph as $p) if (cut($p, 90) !== $p) throw new RuntimeException('Cada frase del titular debe tener máximo 90 caracteres.');
    return implode('; ', $ph);
}
