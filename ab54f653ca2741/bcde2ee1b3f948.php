<?php
declare(strict_types=1);
require __DIR__ . '/lib.php';

// Enlace público estable: siempre entrega el CV vigente.
if (!is_file(CV_PATH)) { http_response_code(404); exit('CV no disponible.'); }
header('Content-Type: application/pdf');
header('Content-Disposition: attachment; filename="' . CV_DOWNLOAD_NAME . '"');
header('Content-Length: ' . filesize(CV_PATH));
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
readfile(CV_PATH);
