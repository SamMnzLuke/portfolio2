<?php
declare(strict_types=1);
require __DIR__ . '/lib.php';

// Devuelve un bloque de certificados (HTML ya escapado) para "Ver más" y la búsqueda.
$before = cut((string)($_GET['before'] ?? ''), 32);
$q = cut(trim((string)($_GET['q'] ?? '')), 80);
try {
    [$rows, $next, $total] = certs_page($before, $q, 12);
} catch (Throwable $t) {
    error_log((string)$t);
    json_out(['error' => 'No disponible'], 503);
}
header('Cache-Control: public, max-age=30');
json_out(['html' => implode('', array_map('cert_card_html', $rows)), 'next' => $next, 'total' => $total]);
