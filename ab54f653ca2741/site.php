<?php
declare(strict_types=1);
require __DIR__ . '/lib.php';

// Caché HTTP: si nada cambió, el navegador recibe "304 Not Modified" (sin descargar la página otra vez)
$mt = function (string $f): int { return (int)@filemtime(__DIR__ . '/' . P_ASSETS . '/' . $f); };
$ver = [$mt('style.css'), $mt('app.js')];
$etag = '"' . md5(content_version() . '|' . filemtime(__FILE__) . '|' . filemtime(__DIR__ . '/lib.php') . '|' . implode('|', $ver)) . '"';
header('ETag: ' . $etag);
header('Cache-Control: public, max-age=0, must-revalidate');
$inm = str_replace('-gzip"', '"', (string)preg_replace('/^W\//', '', trim((string)($_SERVER['HTTP_IF_NONE_MATCH'] ?? ''))));
if ($inm === $etag) { http_response_code(304); exit; }

$home = load_json('home', default_home());
$about = load_json('about', default_about());
$projects = sort_by_order(array_values(array_filter(load_json('projects', default_projects()), fn($p) => !empty($p['published']))));
$experience = sort_by_order(load_json('experience', default_experience()));
$certRows = []; $certNext = null; $certTotal = 0;
if (db_available()) { try { [$certRows, $certNext, $certTotal] = certs_page(0, '', 12); } catch (Throwable $t) { error_log((string)$t); } }
$hasCv = is_file(CV_PATH);
$cats = array_values(array_unique(array_map(fn($p) => $p['category'], $projects)));
$year = date('Y');
$phrases = headline_phrases((string)$home['headline']);
$brand = trim((string)($home['header_name'] ?? '')) !== '' ? (string)$home['header_name'] : (string)$home['name'];        // encabezado independiente
$footerName = trim((string)($home['footer_name'] ?? '')) !== '' ? (string)$home['footer_name'] : (string)$home['name'];  // pie independiente
// CSS y JS van dentro de la página: cero archivos externos que mostrar y menos peticiones en conexiones lentas
$css = (string)@file_get_contents(__DIR__ . '/' . P_ASSETS . '/style.css');
$js = (string)@file_get_contents(__DIR__ . '/' . P_ASSETS . '/app.js');
?><!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= e($home['name']) ?> — <?= e($phrases[0]) ?></title>
<meta name="description" content="<?= e($home['subheadline']) ?>">
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="preload" as="style" href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:wght@500;600&family=Instrument+Sans:wght@400;500;600&display=swap" onload="this.onload=null;this.rel='stylesheet'">
<noscript><link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:wght@500;600&family=Instrument+Sans:wght@400;500;600&display=swap"></noscript>
<style><?= $css ?></style>
<script>(function(){try{var m=document.cookie.match(/(?:^|; )theme=(dark|light)/);var t=localStorage.getItem("theme")||(m&&m[1])||(matchMedia("(prefers-color-scheme: dark)").matches?"dark":"light");document.documentElement.classList.toggle("dark",t==="dark")}catch(e){}})()</script>
</head>
<body>
<a href="#main" class="sr-only skip">Saltar al contenido</a>

<header class="nav">
  <nav class="wrap" aria-label="Principal">
    <a href="#home" class="brand"><?= e($brand) ?></a>
    <ul>
      <li><a href="#about">Sobre mí</a></li><li><a href="#projects">Proyectos</a></li>
      <li><a href="#experience">Experiencia</a></li><li><a href="#certificates">Certificados</a></li>
    </ul>
    <div class="row">
      <?php if ($hasCv): ?><a class="btn primary cv" href="<?= e(cv_url()) ?>" download>Descargar CV</a><?php endif; ?>
      <button class="btn" id="theme" type="button" aria-label="Cambiar tema"></button>
      <button class="btn" id="menu-btn" type="button" aria-expanded="false" aria-controls="menu" aria-label="Menú">☰</button>
    </div>
  </nav>
  <div id="menu">
    <a href="#about">Sobre mí</a><a href="#projects">Proyectos</a><a href="#experience">Experiencia</a><a href="#certificates">Certificados</a>
    <?php if ($hasCv): ?><a href="<?= e(cv_url()) ?>" download style="color:var(--accent);font-weight:600">Descargar CV</a><?php endif; ?>
  </div>
</header>

<main id="main">
  <section id="home" class="wrap hero">
    <div>
      <p class="muted" style="margin:0 0 .75rem"><?= e($home['name']) ?></p>
      <h1 id="typed" data-phrases="<?= e(json_encode($phrases, JSON_UNESCAPED_UNICODE)) ?>" aria-label="<?= e(implode(', ', $phrases)) ?>"><span class="tw" aria-hidden="true"><?= e($phrases[0]) ?></span><span class="caret" aria-hidden="true"></span></h1>
      <p class="lead"><?= e($home['subheadline']) ?></p>
      <div class="row" style="margin-top:2rem">
        <a class="btn primary" href="<?= e($home['cta_href']) ?>"><?= e($home['cta_label']) ?></a>
        <?php if ($hasCv): ?><a class="btn" href="<?= e(cv_url()) ?>" download>Descargar CV</a><?php endif; ?>
      </div>
    </div>
    <?php if (!empty($home['highlights'])): ?>
    <div>
      <ul class="grid hl" style="margin:0">
        <?php foreach ($home['highlights'] as $h): ?><li class="panel" style="font-size:.875rem"><?= e($h) ?></li><?php endforeach; ?>
      </ul>
    </div>
    <?php endif; ?>
  </section>

  <section id="about" class="wrap sec">
    <h2>Sobre mí</h2>
    <div class="about">
      <div>
        <p style="font-size:1.1rem"><?= e($about['bio']) ?></p>
        <?php if (!empty($about['chapters'])): ?>
        <div class="tabs" role="tablist" aria-label="Más sobre mí">
          <?php foreach ($about['chapters'] as $i => $c): ?>
            <button class="btn" role="tab" id="tab-<?= $i ?>" aria-selected="<?= $i === 0 ? 'true' : 'false' ?>" aria-controls="ch-<?= $i ?>" type="button"><?= e($c['title']) ?></button>
          <?php endforeach; ?>
        </div>
        <?php foreach ($about['chapters'] as $i => $c): ?>
          <p class="muted" role="tabpanel" id="ch-<?= $i ?>" aria-labelledby="tab-<?= $i ?>" <?= $i === 0 ? '' : 'hidden' ?>><?= e($c['text']) ?></p>
        <?php endforeach; endif; ?>
      </div>
      <div>
        <?php foreach ($about['skills'] as $g): ?>
          <h3 style="font-size:.9rem;margin-top:1.25rem"><?= e($g['group']) ?></h3>
          <ul class="chips"><?php foreach ($g['items'] as $it): ?><li class="chip"><?= e($it) ?></li><?php endforeach; ?></ul>
        <?php endforeach; ?>
      </div>
    </div>
  </section>

  <section id="projects" class="wrap sec">
    <h2>Proyectos</h2>
    <?php if (!$projects): ?><p class="muted" style="margin-top:2rem">Aún no hay proyectos publicados.</p><?php else: ?>
    <div class="tabs" data-filter-group=".proj" role="group" aria-label="Filtrar por categoría">
      <button class="btn" data-filter="all" aria-pressed="true" type="button">Todos</button>
      <?php foreach ($cats as $c): ?><button class="btn" data-filter="<?= e($c) ?>" aria-pressed="false" type="button"><?= e($c) ?></button><?php endforeach; ?>
    </div>
    <ul class="grid c3">
      <?php foreach ($projects as $p): ?>
      <li class="proj" data-cat="<?= e($p['category']) ?>">
        <button class="panel card" type="button" data-open="p-<?= e($p['id']) ?>">
          <?php if (!empty($p['image'])): ?><img src="<?= e($p['image']) ?>" alt="" loading="lazy"><?php endif; ?>
          <span class="body"><strong class="ttl"><?= e($p['title']) ?></strong><span class="muted" style="font-size:.875rem;display:block;margin-top:.25rem"><?= e($p['summary']) ?></span>
          <span class="chips"><?php foreach (array_slice($p['tags'], 0, 4) as $t): ?><span class="chip"><?= e($t) ?></span><?php endforeach; ?></span></span>
        </button>
      </li>
      <?php endforeach; ?>
    </ul>
    <?php foreach ($projects as $p): ?>
    <dialog id="p-<?= e($p['id']) ?>" aria-label="<?= e($p['title']) ?>"><div class="dlg">
      <div class="dlg-head"><h3><?= e($p['title']) ?></h3><button class="btn sm" type="button" data-close aria-label="Cerrar">✕</button></div>
      <?php if (!empty($p['image'])): ?><img class="full" src="<?= e($p['image']) ?>" alt="Captura de <?= e($p['title']) ?>" style="margin-bottom:1rem"><?php endif; ?>
      <p style="white-space:pre-line"><?= e($p['description'] ?: $p['summary']) ?></p>
      <ul class="chips"><?php foreach ($p['tags'] as $t): ?><li class="chip"><?= e($t) ?></li><?php endforeach; ?></ul>
      <div class="row" style="margin-top:1.25rem">
        <?php if (!empty($p['demo'])): ?><a class="btn primary" href="<?= e($p['demo']) ?>" target="_blank" rel="noopener noreferrer">Ver demo</a><?php endif; ?>
        <?php if (!empty($p['repo'])): ?><a class="btn" href="<?= e($p['repo']) ?>" target="_blank" rel="noopener noreferrer">Repositorio</a><?php endif; ?>
      </div>
    </div></dialog>
    <?php endforeach; endif; ?>
  </section>

  <section id="experience" class="wrap sec">
    <h2>Experiencia y formación</h2>
    <?php if (!$experience): ?><p class="muted" style="margin-top:2rem">Sin registros todavía.</p><?php else: ?>
    <div class="tabs" data-filter-group=".exp" role="group" aria-label="Filtrar trayectoria">
      <button class="btn" data-filter="all" aria-pressed="true" type="button">Todo</button>
      <button class="btn" data-filter="work" aria-pressed="false" type="button">Profesional</button>
      <button class="btn" data-filter="education" aria-pressed="false" type="button">Académica</button>
    </div>
    <ol class="tl">
      <?php foreach ($experience as $i => $x): ?>
      <li class="exp" data-cat="<?= e($x['kind']) ?>">
        <details <?= $i === 0 ? 'open' : '' ?>>
          <summary>
            <span class="when"><?= $x['kind'] === 'work' ? 'Profesional' : 'Académica' ?> · <?= e(fmt_period($x['start'], $x['end'] ?? null)) ?></span>
            <h3 style="font-size:1.3rem"><?= e($x['role']) ?></h3>
            <span class="muted"><?= e($x['org']) ?><?= !empty($x['location']) ? ', ' . e($x['location']) : '' ?></span>
          </summary>
          <?php if (!empty($x['description'])): ?><p class="desc"><?= e($x['description']) ?></p><?php endif; ?>
        </details>
      </li>
      <?php endforeach; ?>
    </ol>
    <?php endif; ?>
  </section>

  <section id="certificates" class="wrap sec">
    <h2>Certificados</h2>
    <?php if ($certTotal === 0): ?><p class="muted" style="margin-top:2rem">Aún no hay certificados publicados.</p><?php else: ?>
    <div class="row cert-tools">
      <p class="muted" id="cert-status" role="status" aria-live="polite">Mostrando <?= count($certRows) ?> de <?= number_format($certTotal, 0, '.', ',') ?></p>
      <div><label class="sr-only" for="cert-q">Buscar certificados</label><input id="cert-q" class="input" type="search" placeholder="Buscar por título o emisor" autocomplete="off" maxlength="80"></div>
    </div>
    <ul id="cert-list" class="grid c4" data-api="<?= e(api_url()) ?>"><?= implode('', array_map('cert_card_html', $certRows)) ?></ul>
    <p id="cert-empty" class="muted" hidden>No hay certificados que coincidan con tu búsqueda.</p>
    <div class="row" style="justify-content:center;margin-top:1.5rem"><button id="cert-more" class="btn" type="button" data-next="<?= e((string)$certNext) ?>" <?= $certNext ? '' : 'hidden' ?>>Ver más certificados</button></div>
    <dialog id="lightbox" class="wide" aria-label="Visor de certificados"><div class="dlg">
      <div class="dlg-head"><h3 id="lb-title"></h3><button class="btn sm" type="button" data-close aria-label="Cerrar">✕</button></div>
      <div id="lb-body"></div>
      <div class="row" style="justify-content:space-between;margin-top:1rem">
        <span class="muted" id="lb-meta" style="font-size:.875rem"></span>
        <span class="row"><button class="btn sm" id="lb-prev" type="button" aria-label="Anterior">←</button><button class="btn sm" id="lb-next" type="button" aria-label="Siguiente">→</button></span>
      </div>
    </div></dialog>
    <?php endif; ?>
  </section>
</main>

<footer>© <?= $year ?> <?= e($footerName) ?></footer>
<script><?= $js ?></script>
</body>
</html>
