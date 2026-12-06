<?php
declare(strict_types=1);
require __DIR__ . '/lib.php';
start_session();

$acc = admin_account();
// Funciona por /lgn y también por el nombre real del archivo (útil si el hosting no activa las URLs cortas)
$direct = strpos((string)($_SERVER['REQUEST_URI'] ?? ''), P_LOGIN) !== false;
$panel = $direct ? u(P_ADMIN . '/index.php') : pub(P_PANEL_URL);
if (!$acc) { header('Location: ' . u(P_SETUP)); exit; }
if (is_admin()) { header('Location: ' . $panel); exit; }

$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (login_blocked()) {
        $error = 'Demasiados intentos. Espera 15 minutos.';
    } else {
        $okEmail = hash_equals((string)$acc['email'], strtolower(trim((string)($_POST['email'] ?? ''))));
        $okPass = password_verify((string)($_POST['password'] ?? ''), (string)$acc['hash']); // siempre se evalúa
        if ($okEmail && $okPass) {
            session_regenerate_id(true);
            $_SESSION['admin'] = true;
            $_SESSION['direct'] = $direct;
            header('Location: ' . $panel); exit;
        }
        login_failed();
        $error = 'Correo o contraseña incorrectos.';
    }
}
?><!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex"><title>Acceso</title><link rel="stylesheet" href="<?= e(asset_url('style.css')) ?>"></head>
<body class="center"><main class="panel narrow">
<h1>Panel de administración</h1>
<form method="post" class="stack"><?= csrf_field() ?>
  <div><label for="email">Correo</label><input class="input" id="email" name="email" type="email" required autocomplete="username"></div>
  <div><label for="password">Contraseña</label><input class="input" id="password" name="password" type="password" required autocomplete="current-password"></div>
  <?php if ($error): ?><p role="alert" class="err"><?= e($error) ?></p><?php endif; ?>
  <button class="btn primary" type="submit">Entrar</button>
</form></main></body></html>
