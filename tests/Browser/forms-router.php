<?php

// Standalone browser fixture: no Laravel bootstrap, database, mail or business actions.
// Run only on loopback: php -S 127.0.0.1:8772 tests/Browser/forms-router.php
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
header('Cache-Control: no-store');

if ($path === '/assets/forms/forms.js') {
    header('Content-Type: text/javascript; charset=utf-8');
    readfile(__DIR__.'/../../public/assets/forms/forms.js');
} elseif ($path === '/') {
    header('Content-Type: text/html; charset=utf-8');
    readfile(__DIR__.'/forms.html');
} elseif ($path === '/echo') {
    header('Content-Type: text/html; charset=utf-8');
    $receipt = ['type' => 'forms-receipt', 'case' => $_GET['case'] ?? '', 'method' => $_SERVER['REQUEST_METHOD'],
        'fields' => $_SERVER['REQUEST_METHOD'] === 'POST' ? $_POST : $_GET];
    echo '<script>parent.postMessage('.json_encode($receipt, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT).', location.origin)</script>';
} elseif ($path === '/away') {
    echo '<!doctype html><html lang="es"><title>Regreso de prueba</title><p>Usa Atrás para comprobar la restauración del formulario.</p></html>';
} else {
    http_response_code(404);
}
