<?php
declare(strict_types=1);
require __DIR__ . '/../lib.php';
require_admin();
ensure_dirs();

$TABS = ['content' => 'Contenido', 'projects' => 'Proyectos', 'experience' => 'Experiencia', 'certificates' => 'Certificados', 'cv' => 'CV'];
start_session();
$view = $_SESSION['view'] ?? [];   // dónde está el usuario dentro del panel; se guarda en sesión, no en la URL
$tab = isset($TABS[$view['tab'] ?? '']) ? (string)$view['tab'] : 'content';
$editId = (string)($view['edit'] ?? ''); $page = max(1, (int)($view['page'] ?? 1)); $q = cut((string)($view['q'] ?? ''), 80);

// ---------- Helpers de formularios ----------
function go(string $tab, string $edit = '', int $page = 1, string $q = ''): void {
    $_SESSION['view'] = ['tab' => $tab, 'edit' => $edit, 'page' => $page, 'q' => $q];
    header('Location: ' . self_url()); exit;   // siempre vuelve a /panel (patrón POST → redirect → GET)
}
/** Botón de navegación interna (envía un POST; la URL no cambia). */
function nav_form(string $label, string $tab, array $p = [], string $cls = 'btn', bool $current = false): void {
    echo '<form method="post" class="inline">', csrf_field(), '<input type="hidden" name="action" value="nav"><input type="hidden" name="tab" value="', e($tab), '">';
    foreach ($p as $k => $v) echo '<input type="hidden" name="', e($k), '" value="', e((string)$v), '">';
    echo '<button class="', e($cls), '" type="submit"', $current ? ' aria-current="page"' : '', '>', e($label), '</button></form>';
}
/** Formulario de navegación oculto, para botones que están dentro de otro formulario (atributo form=). */
function nav_hidden(string $id, string $tab): void {
    echo '<form id="', e($id), '" method="post" hidden>', csrf_field(), '<input type="hidden" name="action" value="nav"><input type="hidden" name="tab" value="', e($tab), '"></form>';
}
function s(string $k, int $max = 200): string { return cut(trim((string)($_POST[$k] ?? '')), $max); }
function need(string $v, string $msg): string { if ($v === '') throw new RuntimeException($msg); return $v; }
function url_or_null(string $k): ?string {
    $v = s($k, 500); if ($v === '') return null;
    if (!preg_match('#^https?://#i', $v) || !filter_var($v, FILTER_VALIDATE_URL)) throw new RuntimeException('URL inválida: debe empezar con http:// o https://');
    return $v;
}
function period(string $k, bool $req = false): ?string {
    $v = s($k, 7);
    if ($v === '') { if ($req) throw new RuntimeException('Falta una fecha de inicio.'); return null; }
    if (!preg_match('/^\d{4}(-(0[1-9]|1[0-2]))?$/', $v)) throw new RuntimeException('Fecha inválida: usa AAAA o AAAA-MM.');
    return $v;
}
function csv(string $k): array { return array_values(array_filter(array_map('trim', explode(',', s($k, 600))), fn($x) => $x !== '')); }
function post_id(): string { $i = (string)($_POST['id'] ?? ''); return preg_match('/^[a-f0-9]{12}$/', $i) ? $i : new_id(); }
function upsert(array $l, array $it): array { foreach ($l as $i => $x) if ($x['id'] === $it['id']) { $l[$i] = $it; return $l; } $l[] = $it; return $l; }
function drop(array $l, string $id): array { return array_values(array_filter($l, fn($x) => $x['id'] !== $id)); }
function find(array $l, string $id): ?array { foreach ($l as $x) if ($x['id'] === $id) return $x; return null; }
function parse_skills(string $t): array {
    $out = [];
    foreach (preg_split('/\R/', $t) as $line) {
        $line = trim($line); if ($line === '') continue;
        $p = explode(':', $line, 2);
        $items = array_values(array_filter(array_map('trim', explode(',', $p[1] ?? '')), fn($x) => $x !== ''));
        $out[] = ['group' => cut(trim($p[0]), 60), 'items' => $items];
    }
    return array_slice($out, 0, 12);
}
function parse_chapters(string $t): array {
    $out = [];
    foreach (preg_split('/\R-{3,}\R/', $t) as $b) {
        $b = trim($b); if ($b === '') continue;
        $lines = preg_split('/\R/', $b, 2);
        $out[] = ['title' => cut(trim($lines[0]), 40), 'text' => cut(trim($lines[1] ?? ''), 1500)];
    }
    return array_slice($out, 0, 6);
}
function field(string $n, string $label, $v = '', string $attr = '', string $hint = '', string $type = 'text'): void {
    echo '<div><label for="f-', $n, '">', e($label), '</label><input class="input" id="f-', $n, '" name="', $n, '" type="', $type, '" value="', e((string)$v), '" ', $attr, '>', $hint ? '<small>' . e($hint) . '</small>' : '', '</div>';
}
function area(string $n, string $label, $v = '', int $rows = 4, string $hint = ''): void {
    echo '<div><label for="f-', $n, '">', e($label), '</label><textarea class="input" id="f-', $n, '" name="', $n, '" rows="', $rows, '">', e((string)$v), '</textarea>', $hint ? '<small>' . e($hint) . '</small>' : '', '</div>';
}
function hidden(string $action, string $id = ''): void { echo csrf_field(), '<input type="hidden" name="action" value="', e($action), '">', $id ? '<input type="hidden" name="id" value="' . e($id) . '">' : ''; }

// ---------- Acciones (POST) ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (empty($_POST) && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) { flash('El archivo supera el límite de subida del servidor (post_max_size).', 'err'); header('Location: ' . self_url()); exit; }
    csrf_check();
    $action = (string)($_POST['action'] ?? '');
    try {
        switch ($action) {
            case 'nav':
                $t = isset($TABS[$_POST['tab'] ?? '']) ? (string)$_POST['tab'] : 'content';
                $ed = (string)($_POST['edit'] ?? ''); if (!preg_match('/^(new|[a-f0-9]{12}|\d{1,12})$/', $ed)) $ed = '';
                go($t, $ed, max(1, (int)($_POST['page'] ?? 1)), cut(trim((string)($_POST['q'] ?? '')), 80));
            case 'save_home':
                $href = need(s('cta_href'), 'Falta el destino del botón.');
                if (!preg_match('#^(\#|/|https?://)#i', $href)) throw new RuntimeException('El destino debe empezar con #, / o http(s)://');
                save_json('home', ['name' => need(s('name', 80), 'Falta el nombre.'), 'header_name' => s('header_name', 80), 'footer_name' => s('footer_name', 120), 'headline' => headline_save(s('headline', 700)),
                    'subheadline' => s('subheadline', 400), 'highlights' => array_slice(csv('highlights'), 0, 3),
                    'cta_label' => need(s('cta_label', 40), 'Falta el texto del botón.'), 'cta_href' => $href]);
                flash('Inicio guardado.'); go('content');
            case 'save_about':
                save_json('about', ['bio' => s('bio', 3000), 'skills' => parse_skills((string)($_POST['skills'] ?? '')), 'chapters' => parse_chapters((string)($_POST['chapters'] ?? ''))]);
                flash('Sobre mí guardado.'); go('content');

            case 'save_project':
                $it = ['id' => post_id(), 'title' => need(s('title', 120), 'Falta el título.'), 'summary' => need(s('summary', 240), 'Falta el resumen.'),
                    'description' => s('description', 4000), 'category' => need(s('category', 40), 'Falta la categoría.'), 'tags' => csv('tags'),
                    'image' => url_or_null('image'), 'demo' => url_or_null('demo'), 'repo' => url_or_null('repo'),
                    'order' => (int)($_POST['order'] ?? 0), 'published' => isset($_POST['published'])];
                save_json('projects', upsert(load_json('projects', default_projects()), $it));
                flash('Proyecto guardado.'); go('projects');
            case 'delete_project':
                save_json('projects', drop(load_json('projects', default_projects()), (string)($_POST['id'] ?? '')));
                flash('Proyecto eliminado.'); go('projects');

            case 'save_experience':
                $kind = ($_POST['kind'] ?? '') === 'education' ? 'education' : 'work';
                $it = ['id' => post_id(), 'kind' => $kind, 'role' => need(s('role', 120), 'Falta el puesto o título.'), 'org' => need(s('org', 120), 'Falta la organización.'),
                    'location' => s('location', 120) ?: null, 'start' => period('start', true), 'end' => period('end'),
                    'description' => s('description', 3000), 'order' => (int)($_POST['order'] ?? 0)];
                save_json('experience', upsert(load_json('experience', default_experience()), $it));
                flash('Registro guardado.'); go('experience');
            case 'delete_experience':
                save_json('experience', drop(load_json('experience', default_experience()), (string)($_POST['id'] ?? '')));
                flash('Registro eliminado.'); go('experience');

            case 'add_cert':
                $issuer = need(s('issuer', 120), 'Falta el emisor.'); $date = period('date');
                $mime = check_upload($_FILES['file'] ?? null, ['image/png', 'image/jpeg', 'image/webp', 'application/pdf']);
                $title = s('title', 160) ?: title_from_filename((string)($_FILES['file']['name'] ?? ''));
                $base = bin2hex(random_bytes(16)); // nombre aleatorio: no se usa el del usuario
                if ($mime === 'application/pdf') {
                    // Llegó un PDF (el navegador no pudo convertirlo): se convierte aquí y NO se guarda el PDF
                    $file = $base . '.jpg'; $dest = CERT_DIR . '/' . $file;
                    try { pdf_to_jpeg($_FILES['file']['tmp_name'], $dest); } catch (RuntimeException $ex) { @unlink($dest); throw $ex; }
                    if (sniff_mime((string)file_get_contents($dest, false, null, 0, 16)) !== 'image/jpeg') { @unlink($dest); throw new RuntimeException('La conversión del PDF no produjo una imagen válida.'); }
                    $mime = 'image/jpeg';
                } else {
                    $file = $base . '.' . ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'][$mime];
                    if (!move_uploaded_file($_FILES['file']['tmp_name'], CERT_DIR . '/' . $file)) throw new RuntimeException('No se pudo guardar el archivo. Revisa los permisos de la carpeta de subidas.');
                }
                $thumb = null;
                if (isset($_FILES['thumb']) && ($_FILES['thumb']['error'] ?? 1) === UPLOAD_ERR_OK) {   // miniatura generada en el navegador
                    $tm = check_upload($_FILES['thumb'], ['image/jpeg', 'image/webp']);
                    $thumb = $base . '_t.' . ($tm === 'image/webp' ? 'webp' : 'jpg');
                    if (!move_uploaded_file($_FILES['thumb']['tmp_name'], CERT_DIR . '/' . $thumb)) $thumb = null;
                }
                if ($thumb === null) $thumb = make_thumb(CERT_DIR . '/' . $file, CERT_DIR . '/' . $base . '_t');   // plan B: GD en el servidor
                cert_insert($title, $issuer, $date, $file, $thumb, $mime);
                bump_version();
                if (isset($_POST['ajax'])) json_out(['ok' => true]);
                flash('Certificado agregado.'); go('certificates');
            case 'save_cert':
                $id = (int)($_POST['id'] ?? 0);
                if (!cert_get($id)) throw new RuntimeException('Certificado no encontrado.');
                db()->prepare('UPDATE certs SET title=?, issuer=?, date=? WHERE id=?')->execute([need(s('title', 160), 'Falta el título.'), need(s('issuer', 120), 'Falta el emisor.'), period('date'), $id]);
                bump_version();
                flash('Certificado actualizado.'); go('certificates');
            case 'delete_cert':
                $id = (int)($_POST['id'] ?? 0); $cur = cert_get($id);
                if ($cur) {
                    foreach ([$cur['file'], $cur['thumb']] as $fn) if ($fn && preg_match('/^[a-f0-9]{32}(_t)?\.(png|jpg|webp|pdf)$/', $fn)) @unlink(CERT_DIR . '/' . $fn);
                    db()->prepare('DELETE FROM certs WHERE id=?')->execute([$id]);
                    bump_version();
                }
                flash('Certificado eliminado.'); go('certificates');

            case 'upload_cv':
                check_upload($_FILES['cv'] ?? null, ['application/pdf']);
                $tmp = CV_PATH . '.new';
                if (!move_uploaded_file($_FILES['cv']['tmp_name'], $tmp)) throw new RuntimeException('No se pudo guardar el CV. Revisa permisos de data/.');
                if (!rename($tmp, CV_PATH)) { @unlink($tmp); throw new RuntimeException('No se pudo reemplazar el CV anterior.'); }
                save_json('cv', ['name' => cut(basename((string)$_FILES['cv']['name']), 200), 'size' => filesize(CV_PATH), 'updated' => date('c')]);
                flash('CV actualizado. El enlace público ya entrega la nueva versión.'); go('cv');
        }
    } catch (RuntimeException $ex) {
        if (isset($_POST['ajax'])) json_out(['error' => $ex->getMessage()], 400);
        flash($ex->getMessage(), 'err'); header('Location: ' . self_url()); exit;   // se conserva la vista actual
    }
}
function str_contains_any(string $a): string {
    foreach (['project' => 'projects', 'experience' => 'experience', 'cert' => 'certificates', 'cv' => 'cv'] as $k => $t) if (strpos($a, $k) !== false) return $t;
    return 'content';
}

$flash = take_flash();
?><!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>Panel</title>
<link rel="stylesheet" href="<?= e(asset_url('style.css')) ?>?v=<?= (int)filemtime(__DIR__ . '/../' . P_ASSETS . '/style.css') ?>">
<script>(function(){try{var m=document.cookie.match(/(?:^|; )theme=(dark|light)/);var t=localStorage.getItem("theme")||(m&&m[1])||(matchMedia("(prefers-color-scheme: dark)").matches?"dark":"light");document.documentElement.classList.toggle("dark",t==="dark")}catch(e){}})()</script>
</head><body><div class="admin">
<header class="row" style="justify-content:space-between">
  <h1>Panel</h1>
  <div class="row"><a class="btn" href="<?= e(pub('')) ?>">Ver sitio</a><button class="btn" id="theme" type="button">☾</button>
    <form method="post" action="<?= e(u(P_LOGOUT)) ?>"><?= csrf_field() ?><button class="btn" type="submit">Salir</button></form></div>
</header>
<nav class="tabs" aria-label="Secciones"><?php foreach ($TABS as $k => $l) nav_form($l, $k, [], 'btn' . ($tab === $k ? ' on' : ''), $tab === $k); ?></nav>
<main style="margin-top:1.5rem">
<?php if ($flash): ?><p role="<?= $flash[0] === 'err' ? 'alert' : 'status' ?>" class="<?= $flash[0] === 'err' ? 'err' : 'okmsg' ?>" style="margin-bottom:1rem"><?= e($flash[1]) ?></p><?php endif; ?>

<?php if ($tab === 'content'): $h = load_json('home', default_home()); $a = load_json('about', default_about()); ?>
  <form method="post" class="panel stack" style="margin-bottom:1.5rem"><?php hidden('save_home'); ?>
    <h2>Inicio</h2>
    <?php field('name', 'Nombre', $h['name'], 'required', 'Se muestra sobre el titular.');
    field('headline', 'Titular animado', $h['headline'], 'required', 'Separa las frases con «;» y se escribirán una por una. Ej.: Data Engineer; Freelancer; Web Designer');
    echo '<div class="two">'; field('header_name', 'Nombre en el encabezado (opcional)', $h['header_name'] ?? '', '', 'Si lo dejas vacío se usa el Nombre.'); field('footer_name', 'Texto del pie de página (opcional)', $h['footer_name'] ?? '', '', 'Se muestra como «© año …». Si lo dejas vacío se usa el Nombre.'); echo '</div>';
    area('subheadline', 'Subtítulo', $h['subheadline']);
    field('highlights', 'Puntos clave (máximo 3)', implode(', ', $h['highlights']), '', 'Separa con comas.'); ?>
    <div class="two"><?php field('cta_label', 'Texto del botón principal', $h['cta_label'], 'required'); field('cta_href', 'Destino del botón', $h['cta_href'], 'required', 'Ej.: #projects o https://…'); ?></div>
    <div><button class="btn primary" type="submit">Guardar cambios</button></div>
  </form>
  <form method="post" class="panel stack"><?php hidden('save_about'); ?>
    <h2>Sobre mí</h2>
    <?php area('bio', 'Biografía', $a['bio'], 5);
    area('skills', 'Habilidades técnicas', implode("\n", array_map(fn($g) => $g['group'] . ': ' . implode(', ', $g['items']), $a['skills'])), 6, 'Una línea por grupo: «Grupo: item, item».');
    area('chapters', 'Biografía interactiva (capítulos)', implode("\n---\n", array_map(fn($c) => $c['title'] . "\n" . $c['text'], $a['chapters'])), 10, 'Separa capítulos con una línea «---». La primera línea de cada bloque es el título.'); ?>
    <div><button class="btn primary" type="submit">Guardar cambios</button></div>
  </form>

<?php elseif ($tab === 'projects'): $list = sort_by_order(load_json('projects', default_projects()));
  $cur = $editId === 'new' ? ['id' => '', 'title' => '', 'summary' => '', 'description' => '', 'category' => '', 'tags' => [], 'image' => '', 'demo' => '', 'repo' => '', 'order' => count($list), 'published' => true] : find($list, $editId);
  if ($cur): ?>
  <form method="post" class="panel stack"><?php hidden('save_project', $cur['id']); ?>
    <h2><?= $cur['id'] ? 'Editar proyecto' : 'Nuevo proyecto' ?></h2>
    <?php field('title', 'Título', $cur['title'], 'required'); field('summary', 'Resumen (una línea)', $cur['summary'], 'required'); area('description', 'Descripción', $cur['description']);
    field('category', 'Categoría', $cur['category'], 'required', 'Se usa para el filtro del sitio. Ej.: Datos, Web.'); field('tags', 'Tecnologías', implode(', ', $cur['tags']), '', 'Separa con comas.');
    field('image', 'URL de la imagen', $cur['image'] ?? '', '', '', 'url'); field('demo', 'URL de la demo', $cur['demo'] ?? '', '', '', 'url'); field('repo', 'URL del repositorio', $cur['repo'] ?? '', '', '', 'url');
    field('order', 'Orden (menor = primero)', $cur['order'], '', '', 'number'); ?>
    <label style="display:flex;gap:.5rem;align-items:center"><input type="checkbox" name="published" <?= $cur['published'] ? 'checked' : '' ?>> Publicado en el sitio</label>
    <div class="row"><button class="btn primary" type="submit">Guardar</button><button class="btn" type="submit" form="nav-p">Cancelar</button></div>
  </form><?php nav_hidden('nav-p', 'projects'); ?>
  <?php else: ?>
  <?php nav_form('+ Agregar proyecto', 'projects', ['edit' => 'new'], 'btn primary'); ?>
  <?php if (!$list): ?><p class="muted">Aún no hay proyectos. Agrega el primero.</p><?php endif; ?>
  <ul class="list"><?php foreach ($list as $p): ?><li><div class="t"><b><?= e($p['title']) ?></b><span class="muted"><?= e($p['category']) ?><?= $p['published'] ? '' : ' · borrador' ?></span></div>
    <div class="row"><?php nav_form('Editar', 'projects', ['edit' => $p['id']], 'btn sm'); ?>
    <form method="post" onsubmit="return confirm('¿Eliminar este proyecto?')"><?php hidden('delete_project', $p['id']); ?><button class="btn sm danger" type="submit">Eliminar</button></form></div></li><?php endforeach; ?></ul>
  <?php endif; ?>

<?php elseif ($tab === 'experience'): $list = sort_by_order(load_json('experience', default_experience()));
  $cur = $editId === 'new' ? ['id' => '', 'kind' => 'work', 'role' => '', 'org' => '', 'location' => '', 'start' => '', 'end' => '', 'description' => '', 'order' => count($list)] : find($list, $editId);
  if ($cur): ?>
  <form method="post" class="panel stack"><?php hidden('save_experience', $cur['id']); ?>
    <h2><?= $cur['id'] ? 'Editar registro' : 'Nuevo registro' ?></h2>
    <div><label for="f-kind">Tipo</label><select class="input" id="f-kind" name="kind"><option value="work" <?= $cur['kind'] === 'work' ? 'selected' : '' ?>>Profesional</option><option value="education" <?= $cur['kind'] === 'education' ? 'selected' : '' ?>>Académica</option></select></div>
    <?php field('role', 'Puesto o título', $cur['role'], 'required'); field('org', 'Organización', $cur['org'], 'required'); field('location', 'Ubicación', $cur['location'] ?? '');
    echo '<div class="two">'; field('start', 'Inicio', $cur['start'], 'required placeholder="2023-05" pattern="\d{4}(-\d{2})?"', 'AAAA o AAAA-MM'); field('end', 'Fin (vacío = actualidad)', $cur['end'] ?? '', 'pattern="\d{4}(-\d{2})?"', 'AAAA o AAAA-MM'); echo '</div>';
    area('description', 'Descripción', $cur['description']); field('order', 'Orden (menor = primero)', $cur['order'], '', '', 'number'); ?>
    <div class="row"><button class="btn primary" type="submit">Guardar</button><button class="btn" type="submit" form="nav-e">Cancelar</button></div>
  </form><?php nav_hidden('nav-e', 'experience'); ?>
  <?php else: ?>
  <?php nav_form('+ Agregar registro', 'experience', ['edit' => 'new'], 'btn primary'); ?>
  <?php if (!$list): ?><p class="muted">Aún no hay registros.</p><?php endif; ?>
  <ul class="list"><?php foreach ($list as $x): ?><li><div class="t"><b><?= e($x['role']) ?></b><span class="muted"><?= e($x['org']) ?></span></div>
    <div class="row"><?php nav_form('Editar', 'experience', ['edit' => $x['id']], 'btn sm'); ?>
    <form method="post" onsubmit="return confirm('¿Eliminar este registro?')"><?php hidden('delete_experience', $x['id']); ?><button class="btn sm danger" type="submit">Eliminar</button></form></div></li><?php endforeach; ?></ul>
  <?php endif; ?>

<?php elseif ($tab === 'certificates'): ?>
  <?php if (!db_available()): ?>
  <p role="alert" class="err">Tu hosting no tiene la extensión <code>pdo_sqlite</code>. Actívala en cPanel → «Select PHP Version» → Extensiones y recarga esta página.</p>
  <?php else:
    $cur = ($editId !== '' && ctype_digit($editId)) ? cert_get((int)$editId) : null;
    if ($cur): ?>
  <form method="post" class="panel stack"><?php hidden('save_cert', (string)$cur['id']); ?>
    <h2>Editar certificado</h2>
    <?php field('title', 'Título', $cur['title'], 'required'); field('issuer', 'Emisor', $cur['issuer'], 'required'); field('date', 'Fecha de emisión', $cur['date'] ?? '', 'pattern="\d{4}(-\d{2})?"', 'AAAA o AAAA-MM'); ?>
    <div class="row"><button class="btn primary" type="submit">Guardar</button><button class="btn" type="submit" form="nav-c">Cancelar</button></div>
  </form><?php nav_hidden('nav-c', 'certificates'); ?>
  <?php else:
    $per = 25;
    [$rows, $total] = certs_offset($q, ($page - 1) * $per, $per);
    $pages = max(1, (int)ceil($total / $per));
    ?>
  <form id="cert-form" method="post" enctype="multipart/form-data" class="panel stack"><?php hidden('add_cert'); ?>
    <h2>Agregar certificados</h2>
    <div class="two"><?php field('issuer', 'Emisor', '', 'required'); field('date', 'Fecha (AAAA o AAAA-MM, opcional)', '', 'pattern="\d{4}(-\d{2})?"'); ?></div>
    <?php field('title', 'Título (opcional)', '', '', 'Si lo dejas vacío se usa el nombre de cada archivo. Con varios archivos siempre se usa el nombre de cada uno.'); ?>
    <div><label for="f-file">Archivos (PNG, JPG, WEBP o PDF) — puedes seleccionar cientos a la vez</label>
      <input class="input" id="f-file" name="file" type="file" multiple accept="image/png,image/jpeg,image/webp,application/pdf" required>
      <small>Cada archivo se optimiza en tu navegador antes de subir (imagen ligera + miniatura). Los PDF se convierten a imagen (primera página).</small></div>
    <progress id="cert-progress" hidden value="0" max="1"></progress>
    <p id="cert-status" role="status" class="okmsg" style="margin:0"></p>
    <ul id="cert-errors" class="list"></ul>
    <div><button class="btn primary" type="submit">Subir</button></div>
  </form>

  <form method="post" class="row" style="margin-top:1.5rem" role="search"><?= csrf_field() ?><input type="hidden" name="action" value="nav"><input type="hidden" name="tab" value="certificates">
    <input class="input" style="flex:1;min-width:12rem" type="search" name="q" value="<?= e($q) ?>" placeholder="Buscar por título o emisor" aria-label="Buscar certificados"><button class="btn" type="submit">Buscar</button></form>
  <p class="muted" style="margin:1rem 0 0"><?= number_format($total, 0, '.', ',') ?> certificado<?= $total === 1 ? '' : 's' ?><?= $q !== '' ? ' encontrados' : '' ?> · página <?= $page ?> de <?= $pages ?></p>
  <ul class="list"><?php foreach ($rows as $c): $t = $c['thumb'] ?: $c['file']; ?><li>
    <?php if ($c['mime'] !== 'application/pdf'): ?><img class="thumb-s" src="<?= e(img_url($t)) ?>" alt="" loading="lazy" width="56" height="42"><?php endif; ?>
    <div class="t" style="flex:1"><b><?= e($c['title']) ?></b><span class="muted"><?= e($c['issuer']) ?> · <a href="<?= e(img_url($c['file'])) ?>" target="_blank" rel="noopener">ver archivo</a></span></div>
    <div class="row"><?php nav_form('Editar', 'certificates', ['edit' => $c['id']], 'btn sm'); ?>
    <form method="post" onsubmit="return confirm('¿Eliminar este certificado y su archivo?')"><?php hidden('delete_cert', (string)$c['id']); ?><button class="btn sm danger" type="submit">Eliminar</button></form></div></li><?php endforeach; ?></ul>
  <?php if ($pages > 1): ?><nav class="row" style="justify-content:center;margin-top:1rem" aria-label="Paginación">
    <?php if ($page > 1): ?><?php nav_form('← Anterior', 'certificates', ['page' => $page - 1, 'q' => $q], 'btn sm'); ?><?php endif; ?>
    <?php if ($page < $pages): ?><?php nav_form('Siguiente →', 'certificates', ['page' => $page + 1, 'q' => $q], 'btn sm'); ?><?php endif; ?></nav><?php endif; ?>
  <?php endif; endif; ?>

<?php else: $cv = load_json('cv', null); ?>
  <form method="post" enctype="multipart/form-data" class="panel stack"><?php hidden('upload_cv'); ?>
    <h2>Currículum (PDF)</h2>
    <p class="muted" style="margin:0">Al subir un archivo nuevo reemplaza al anterior. El botón público de descarga (<code><?= e(cv_url()) ?></code>) siempre entrega la versión más reciente.</p>
    <p style="margin:0"><?= $cv && is_file(CV_PATH) ? '<b>' . e($cv['name']) . '</b> · ' . round($cv['size'] / 1024) . ' KB · actualizado ' . e(date('d/m/Y H:i', strtotime($cv['updated']))) . ' — <a href="' . e(cv_url()) . '" target="_blank" rel="noopener">ver versión pública</a>' : 'Aún no hay un CV publicado.' ?></p>
    <div><label for="f-cv">Seleccionar PDF (máx. 4 MB)</label><input class="input" id="f-cv" name="cv" type="file" accept="application/pdf" required></div>
    <div><button class="btn primary" type="submit"><?= $cv ? 'Reemplazar CV' : 'Subir CV' ?></button></div>
  </form>
<?php endif; ?>
</main></div><script src="<?= e(asset_url('app.js')) ?>?v=<?= (int)filemtime(__DIR__ . '/../' . P_ASSETS . '/app.js') ?>" defer></script><?php if ($tab === 'certificates'): ?><script src="<?= e(asset_url('admin.js')) ?>?v=<?= (int)filemtime(__DIR__ . '/../' . P_ASSETS . '/admin.js') ?>" defer></script><?php endif; ?></body></html>
