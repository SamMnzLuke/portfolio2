<?php
declare(strict_types=1);
require __DIR__ . '/lib.php';
start_session();

// Se usa UNA sola vez para crear el administrador. Después, BORRA este archivo del servidor.
if (admin_account()) not_found(); // ya configurado: esta página deja de existir

$error = null; $done = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $email = trim((string)($_POST['email'] ?? '')); $pwd = (string)($_POST['password'] ?? '');
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $error = 'Escribe un correo válido.';
    elseif (strlen($pwd) < 12) $error = 'La contraseña debe tener al menos 12 caracteres.';
    elseif ($pwd !== (string)($_POST['password2'] ?? '')) $error = 'Las contraseñas no coinciden.';
    else {
        try { save_json('admin', ['email' => strtolower($email), 'hash' => password_hash($pwd, PASSWORD_DEFAULT)]); $done = true; }
        catch (RuntimeException $ex) { $error = $ex->getMessage(); }
    }
}
?><!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex"><title>Configuración inicial</title><link rel="stylesheet" href="<?= e(asset_url('style.css')) ?>"></head>
<body class="center"><main class="panel narrow">
<h1>Configuración inicial</h1>
<?php if ($done): ?>
  <p>Administrador creado. <strong>Ahora elimina <code><?= e(P_SETUP) ?></code> del servidor</strong> y entra al panel.</p>
  <p><a class="btn primary" href="<?= e(pub(P_LOGIN_URL)) ?>">Ir al login</a></p>
<?php else: ?>
  <form method="post" class="stack"><?= csrf_field() ?>
    <div><label for="email">Correo de administrador</label><input class="input" id="email" name="email" type="email" required autocomplete="username"></div>
    <div><label for="password">Contraseña (mínimo 12 caracteres)</label><input class="input" id="password" name="password" type="password" required minlength="12" autocomplete="new-password"></div>
    <div><label for="password2">Repite la contraseña</label><input class="input" id="password2" name="password2" type="password" required minlength="12" autocomplete="new-password"></div>
    <?php if ($error): ?><p role="alert" class="err"><?= e($error) ?></p><?php endif; ?>
    <button class="btn primary" type="submit">Crear administrador</button>
  </form>
<?php endif; ?>
</main></body></html>
