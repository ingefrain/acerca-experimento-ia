<?php

use Symfony\Component\Process\Process;

// SQLite-only test suites use ephemeral memory, never a persistent database.
require dirname(__DIR__, 2).'/vendor/autoload.php';
$root = dirname(__DIR__, 2);
$dir = $argv[1] ?? throw new RuntimeException('Evidence directory required.');
$selection = $argv[2] ?? null;
$tag = ($selection ? 'sqlite-selected-' : 'sqlite-general-').gmdate('Ymd-His');
$xml = new SimpleXMLElement(file_get_contents($root.'/phpunit.xml'));
$xml['bootstrap'] = $root.'/tests/Support/test-bootstrap.php';
unset($xml->testsuites);
$suite = $xml->addChild('testsuites')->addChild('testsuite');
$suite->addAttribute('name', 'Offline SQLite memory audit');
foreach ($selection ? json_decode(file_get_contents($selection), true, flags: JSON_THROW_ON_ERROR) : ['tests/Unit', 'tests/Feature'] as $path) {
    $suite->addChild(is_dir($root.'/'.$path) ? 'directory' : 'file', $root.'/'.$path);
}
$env = ['ACERCA_BILLING_LAB' => '0', 'ACERCA_OFFLINE_AUDIT' => '1', 'APP_ENV' => 'testing',
    'APP_URL' => 'http://localhost', 'APP_KEY' => 'base64:'.base64_encode(random_bytes(32)),
    'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => ':memory:', 'DB_URL' => '',
    'DB_USERNAME' => '', 'DB_PASSWORD' => '', 'MERCADOPAGO_ENABLED' => 'false',
    'MERCADOPAGO_ACCESS_TOKEN' => '', 'MERCADOPAGO_PUBLIC_KEY' => '', 'MERCADOPAGO_WEBHOOK_SECRET' => '',
    'NOTIFICATIONS_EMAIL_ENABLED' => 'false', 'NOTIFICATIONS_INTERNAL_ENABLED' => 'false', 'TELEGRAM_ENABLED' => 'false'];
foreach ($env as $key => $value) {
    foreach ($xml->php->env as $node) {
        if ((string) $node['name'] === $key) {
            $node['value'] = $value;
        }
    }
    $node = $xml->php->addChild('env');
    $node->addAttribute('name', $key);
    $node->addAttribute('value', $value);
    $node->addAttribute('force', 'true');
}
$xml->asXML($dir.'/'.$tag.'.xml');
$process = new Process([PHP_BINARY, $root.'/vendor/phpunit/phpunit/phpunit', '-c', $dir.'/'.$tag.'.xml', '--log-junit', $dir.'/'.$tag.'-junit.xml', '--debug'], $root, $env);
$process->setTimeout(1800);
$log = fopen($dir.'/'.$tag.'.log', 'w');
$exit = $process->run(function ($type, $data) use ($log) {
    fwrite($log, $data);
});
fclose($log);
echo json_encode(['exit' => $exit, 'log' => $dir.'/'.$tag.'.log', 'engine' => 'sqlite :memory:']);
