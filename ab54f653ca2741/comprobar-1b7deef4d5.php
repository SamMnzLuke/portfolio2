<?php
declare(strict_types=1);
require __DIR__ . '/lib.php';
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');

$root = dirname(__DIR__);
$ht = is_file($root . '/.htaccess') ? (string)file_get_contents($root . '/.htaccess') : '';
$checks = [
    ['PHP 7.4 o superior (tienes ' . PHP_VERSION . ')', version_compare(PHP_VERSION, '7.4.0', '>='), 'Cambia la versión de PHP en cPanel → Select PHP Version.'],
    ['Extensión pdo_sqlite (certificados)', db_available(), 'Actívala en cPanel → Select PHP Version → Extensiones.'],
    ['Extensión mbstring', extension_loaded('mbstring'), 'Recomendada; actívala en las mismas Extensiones.'],
    ['index.php está en la raíz del dominio', is_file($root . '/index.php'), 'Sube index.php a la raíz (public_html).'],
    ['.htaccess está en la raíz del dominio', is_file($root . '/.htaccess'), 'Es un archivo oculto: activa «mostrar archivos ocultos» y súbelo.'],
    ['El .htaccess de la raíz es el de esta versión', strpos($ht, P_APP . '/') !== false, 'Tienes un .htaccess viejo: reemplázalo por el nuevo (o pega su bloque RewriteRule).'],
    ['Se puede escribir en la carpeta de la app (datos y subidas)', is_writable(__DIR__), 'Da permiso de escritura (755) a la carpeta ' . P_APP . '.'],
];
?><!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex"><title>Comprobación</title>
<link rel="stylesheet" href="<?= e(asset_url('style.css')) ?>"></head><body style="padding:1.25rem"><main class="panel" style="max-width:44rem;margin:0 auto">
<h1 style="font-size:1.5rem">Comprobación del servidor</h1>
<ul class="list">
<?php foreach ($checks as [$label, $ok, $hint]): ?>
  <li><div class="t" style="white-space:normal"><b style="white-space:normal"><?= $ok ? '✅' : '❌' ?> <?= e($label) ?></b><?php if (!$ok): ?><span class="muted" style="white-space:normal"><?= e($hint) ?></span><?php endif; ?></div></li>
<?php endforeach; ?>
  <li><div class="t" style="white-space:normal"><b id="rw" style="white-space:normal">⏳ Probando la URL corta de login…</b><span class="muted" id="rwh" style="white-space:normal"></span></div></li>
  <li><div class="t" style="white-space:normal"><b id="rw2" style="white-space:normal">⏳ Probando las rutas cortas de archivos…</b><span class="muted" id="rwh2" style="white-space:normal"></span></div></li>
</ul>
<p class="muted">Cuando todo esté en ✅, <b>borra este archivo del servidor</b>.</p>
</main>
<script>
const hint = 'Las reglas de .htaccess no se están aplicando: revisa los ❌ de arriba y que tu hosting tenga mod_rewrite. Si no puedes activarlo, pon P_PRETTY en false en config.php para usar las rutas reales.';
[['rw', 'rwh', 'La URL corta de login', <?= json_encode(pub(P_LOGIN_URL)) ?>], ['rw2', 'rwh2', 'Las rutas cortas de archivos (/a/…)', <?= json_encode(pub('a/style.css')) ?>]].forEach(([id, h, label, url]) =>
  fetch(url, { cache: 'no-store' }).then(r => {
    document.getElementById(id).textContent = (r.status === 200 ? '✅ ' : '❌ ') + label + ' responde (código ' + r.status + ')';
    if (r.status !== 200) document.getElementById(h).textContent = hint;
  }).catch(() => { document.getElementById(id).textContent = '❌ No se pudo probar: ' + label; }));
</script></body></html>
