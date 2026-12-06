<?php
declare(strict_types=1);
require __DIR__ . '/lib.php';
start_session();
$direct = !empty($_SESSION['direct']);
if ($_SERVER['REQUEST_METHOD'] === 'POST') { csrf_check(); $_SESSION = []; session_destroy(); }
header('Location: ' . ($direct ? u(P_LOGIN) : pub(P_LOGIN_URL)));
