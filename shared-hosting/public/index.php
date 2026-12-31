<?php
declare(strict_types=1);

ini_set('display_errors', '0');
header('Cache-Control: no-store');
header("Content-Security-Policy: default-src 'none'; style-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
try {
    require dirname(__DIR__) . '/msa-private/app.php';
} catch (Throwable $error) {
    http_response_code(503);
    echo 'Service unavailable.';
}
