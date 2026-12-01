<?php

require dirname(__DIR__, 2).'/vendor/autoload.php';

// Credentials stay in memory. Never use the development .env for this runner.
$root = dirname(__DIR__, 2);
$env = Dotenv\Dotenv::parse(file_get_contents($root.'/.env.testing'));
foreach (['DB_HOST' => '127.0.0.1', 'DB_DATABASE' => 'acerca_test', 'DB_USERNAME' => 'acerca_test_runner'] as $key => $expected) {
    if (($env[$key] ?? '') !== $expected) throw new RuntimeException('Unexpected testing identity: '.$key);
}
if (!empty($env['DB_URL']) || (string) ($env['DB_PORT'] ?? '5432') !== '5432') throw new RuntimeException('Unsafe testing endpoint.');
if (array_slice($argv, 1) !== [] && array_slice($argv, 1) !== ['--check']) {
    throw new RuntimeException('This PostgreSQL runner executes only its dedicated SEO PostgreSQL suite; use the SQLite runner for general feature tests.');
}
try {
    $pdo = new PDO('pgsql:host=127.0.0.1;port=5432;dbname=acerca_test', $env['DB_USERNAME'], $env['DB_PASSWORD'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
} catch (PDOException $error) {
    // Do not echo connection details that may include credentials.
    throw new RuntimeException('Dedicated testing connection unavailable; SQLSTATE '.$error->getCode());
}
$identity = $pdo->query('SELECT current_database() AS db, current_user AS role, inet_server_addr() AS host, inet_server_port() AS port')->fetch(PDO::FETCH_ASSOC);
if ($identity !== ['db' => 'acerca_test', 'role' => 'acerca_test_runner', 'host' => '127.0.0.1', 'port' => 5432]) throw new RuntimeException('Unexpected effective testing identity.');
echo json_encode($identity, JSON_UNESCAPED_SLASHES).PHP_EOL;
if (in_array('--check', $argv, true)) exit(0);

$schema = 'agenda_test_'.bin2hex(random_bytes(6));
// No IF NOT EXISTS: a collision must fail before running any migrations.
$pdo->exec('CREATE SCHEMA "'.$schema.'"');
echo 'Isolated schema: '.$schema.PHP_EOL;
try {
    $process = new Symfony\Component\Process\Process([
        PHP_BINARY, $root.'/vendor/phpunit/phpunit/phpunit', '-c', $root.'/phpunit.seo-postgres.xml',
    ], $root, [
        'ACERCA_SEO_TEST_SCHEMA' => $schema, 'ACERCA_TRIAL_REGRESSION_SCHEMA' => false,
        'DB_PASSWORD' => $env['DB_PASSWORD'], 'APP_KEY' => $env['APP_KEY'],
    ]);
    $process->setTimeout(1800);
    $code = $process->run(function ($type, $data) { echo $data; });
} finally {
    if ($pdo->query('SELECT current_database()')->fetchColumn() !== 'acerca_test') throw new RuntimeException('Cleanup denied: unexpected database.');
    // Only the schema created above is removed; no existing schema/database is reset.
    $pdo->exec('DROP SCHEMA "'.$schema.'" CASCADE');
    echo 'Removed own isolated schema: '.$schema.PHP_EOL;
}
exit($code);
