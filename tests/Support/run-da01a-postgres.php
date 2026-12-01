<?php

// Creates a new cluster; never reads .env or connects to the habitual PostgreSQL port.
require dirname(__DIR__, 2).'/vendor/autoload.php';

use Symfony\Component\Process\Process;
use Tests\Support\Da01aPostgresEnvironment;

$root = dirname(__DIR__, 2);
$bin = 'C:/Program Files/PostgreSQL/18/bin/';
$increment = match(getenv('DA01_TEST_INCREMENT')) { '502'=>'502','b'=>'b', default=>'a' };
$scope = $increment==='502' ? 'labor502' : 'da01'.$increment;
$manifestKey = strtoupper($scope).'_PG_MANIFEST';
$port = match($increment) { '502'=>55443,'b'=>55442,default=>55441 };
if (getenv('DA01A_PG_MANIFEST') || getenv('DA01B_PG_MANIFEST') || getenv('LABOR502_PG_MANIFEST')) throw new RuntimeException('Runner must create its own manifest.');
$nonce = bin2hex(random_bytes(6));
$base = sys_get_temp_dir().'/acerca-'.$scope.'-pg-'.$nonce;
$data = $base.'/data';
$database = 'acerca_'.$scope.'_test_'.$nonce;
$runner = $scope.'_runner_'.$nonce;
$owner = $scope.'_owner_'.$nonce;
$evidence = $root.'/docs/asistencia/evidencias/'.strtoupper($scope).'_POSTGRESQL.txt';
if ($increment==='502' && getenv('LABOR502_ONLY_DOMAIN')==='1') $evidence=$root.'/docs/asistencia/evidencias/LABOR502_POSTGRESQL_CONCURRENCIA.txt';
if (getenv('ACERCA_FLOW506_TEST')==='1') $evidence=$root.'/docs/asistencia/evidencias/FLOW506_POSTGRESQL.txt';
$log = '';
$emit = function (string $text) use (&$log) { $log .= $text; echo $text; };
$run = function (array $command, array $env = [], int $timeout = 120) use ($root): string {
    $process = new Process($command, $root, $env, null, $timeout);
    $process->mustRun();
    return $process->getOutput().$process->getErrorOutput();
};
$socket = @fsockopen('127.0.0.1', $port, $errno, $error, 1);
if ($socket) { fclose($socket); throw new RuntimeException('Dedicated port already in use; no existing server will be reused.'); }
if (file_exists($base) || ! mkdir($base)) throw new RuntimeException('Temporary cluster must be new.');
$started = false;
$admin = null;
$exit = 1;
try {
    $run([$bin.'initdb.exe', '-D', $data, '-U', $owner, '--auth=trust', '--encoding=UTF8', '--locale=C']);
    $run([$bin.'pg_ctl.exe', '-D', $data, '-l', $base.'/server.log', '-o', '-h 127.0.0.1 -p '.$port, '-w', '-t', '30', 'start']);
    $started = true;
    $connect = fn (string $db, string $user) => new PDO('pgsql:host=127.0.0.1;port='.$port.';dbname='.$db, $user, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $admin = $connect('postgres', $owner);
    $actual = $admin->query('SHOW data_directory')->fetchColumn();
    if (realpath($actual) !== realpath($data)) throw new RuntimeException('New server data directory mismatch.');
    $system = $admin->query('SELECT system_identifier::text FROM pg_control_system()')->fetchColumn();
    $admin->exec('CREATE ROLE '.$runner.' LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE NOREPLICATION NOBYPASSRLS');
    $admin->exec('CREATE DATABASE '.$database.' OWNER '.$owner);
    $admin->exec('REVOKE ALL ON DATABASE '.$database.' FROM PUBLIC');
    $admin->exec('GRANT CONNECT, TEMPORARY ON DATABASE '.$database.' TO '.$runner);
    foreach (['postgres', 'template1'] as $db) $admin->exec('REVOKE CONNECT ON DATABASE '.$db.' FROM PUBLIC');
    $provision = $connect($database, $owner);
    $provision->exec('ALTER SCHEMA public OWNER TO '.$runner);
    $provision->exec('CREATE SCHEMA da01a_guard AUTHORIZATION '.$owner);
    $provision->exec('CREATE FUNCTION da01a_guard.identity() RETURNS TABLE(data_directory text, system_identifier text)
        LANGUAGE sql SECURITY DEFINER SET search_path = pg_catalog AS $$
        SELECT current_setting(\'data_directory\'), system_identifier::text FROM pg_control_system() $$');
    $provision->exec('REVOKE ALL ON FUNCTION da01a_guard.identity() FROM PUBLIC');
    $provision->exec('GRANT USAGE ON SCHEMA da01a_guard TO '.$runner);
    $provision->exec('GRANT EXECUTE ON FUNCTION da01a_guard.identity() TO '.$runner);
    file_put_contents($base.'/manifest.json', json_encode(['database' => $database, 'username' => $runner,
        'data_directory' => $data, 'system_identifier' => $system], JSON_PRETTY_PRINT));
    putenv($manifestKey.'='.$base.'/manifest.json');
    $pdo = $connect($database, $runner);
    $identity = Da01aPostgresEnvironment::verify($pdo);
    $emit(strtoupper($scope)." PostgreSQL: local disposable cluster; fictitious data only.\n".json_encode($identity, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n");
    // Build a private PHPUnit configuration from the maintained normal configuration.
    $xml = new DOMDocument;
    $xml->load($root.'/phpunit.xml');
    $xml->documentElement->setAttribute('bootstrap', $root.'/tests/Support/test-bootstrap.php');
    $xpath = new DOMXPath($xml);
    foreach ($xpath->query('//testsuite/directory|//source/include/directory') as $node) $node->nodeValue = $root.'/'.$node->nodeValue;
    $settings = ['APP_ENV' => 'testing', 'APP_URL' => 'http://localhost', 'APP_KEY' => 'base64:'.base64_encode(str_repeat('d', 32)),
        'DB_CONNECTION' => 'pgsql', 'DB_HOST' => '127.0.0.1', 'DB_PORT' => (string)$port, 'DB_DATABASE' => $database,
        'DB_USERNAME' => $runner, 'DB_PASSWORD' => '', 'DB_URL' => '', 'DB_SEARCH_PATH' => 'public', 'DB_SSLMODE' => 'disable',
        'ACERCA_FLOW506_TEST' => getenv('ACERCA_FLOW506_TEST') ?: '', 'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'array', 'MAIL_MAILER' => 'array', 'QUEUE_CONNECTION' => 'sync',
        $manifestKey => $base.'/manifest.json', 'ACERCA_OFFLINE_AUDIT' => '1', 'BCRYPT_ROUNDS' => '4',
        'NOTIFICATIONS_EMAIL_ENABLED' => 'false', 'NOTIFICATIONS_INTERNAL_ENABLED' => 'false', 'TELEGRAM_ENABLED' => 'false',
        'ACERCA_TRIAL_REGRESSION_SCHEMA' => '', 'ACERCA_SEO_TEST_SCHEMA' => '', 'ACERCA_BILLING_LAB' => '', 'DEMO_PG_TEST_DIR' => '', 'DA01A_EXPORT_UI' => '', 'DA01B_EXPORT_UI' => ''];
    foreach ($settings as $name => $value) {
        $node = $xpath->query('//php/env[@name="'.$name.'"]')->item(0);
        if (! $node) { $node = $xml->createElement('env'); $xpath->query('//php')->item(0)->appendChild($node); $node->setAttribute('name', $name); }
        $node->setAttribute('value', $value); $node->setAttribute('force', 'true');
    }
    $xml->save($base.'/phpunit.xml');
    $cases = ['EmployeeAccessTest', 'EmployeeAccessViewsTest', 'AccountActivationTest', 'RememberLoginTest', 'PasswordRecoveryTest',
        'LoginRateLimitTest', 'SaasMembersTest', 'SaasIsolationTest', 'ProfileMenuTest', 'AdminNavigationTest'];
    if (in_array($increment,['b','502'],true)) $cases = [...$cases, 'ClientOnboardingTest', 'CommercialExecutiveTest', 'WelcomePresentationTest', 'EmployeeIdentityTest', 'EmployeeIdentityViewsTest'];
    if ($increment==='502') $cases=[...$cases,'LaborDomainTest','LaborViewsTest'];
    if (getenv('ACERCA_FLOW506_TEST')==='1') $cases=[...$cases,'PersonalPortal503Test','LaborPrivacy503Test','LaborBinding504Test','LaborCenters505Test','LaborAttendance506Test','FirstAttendanceViewsTest','FirstAttendanceSecurityTest'];
    $commands = [
        [PHP_BINARY, 'vendor/phpunit/phpunit/phpunit', '-c', $base.'/phpunit.xml', '--colors=never', '--do-not-cache-result', '--filter', '('.implode('|', $cases).')::'],
        [PHP_BINARY, 'vendor/phpunit/phpunit/phpunit', '-c', $base.'/phpunit.xml', '--colors=never', '--do-not-cache-result', 'tests/Postgres/EmployeeAccessPostgresTest.php'],
    ];
    if (in_array($increment,['b','502'],true)) $commands[] = [PHP_BINARY, 'vendor/phpunit/phpunit/phpunit', '-c', $base.'/phpunit.xml', '--colors=never', '--do-not-cache-result', 'tests/Postgres/EmployeeIdentityPostgresTest.php'];
    if ($increment==='502') $commands[] = [PHP_BINARY, 'vendor/phpunit/phpunit/phpunit', '-c', $base.'/phpunit.xml', '--colors=never', '--do-not-cache-result', 'tests/Postgres/LaborPostgresTest.php'];
    if ($increment==='502' && getenv('LABOR502_ONLY_DOMAIN')==='1') $commands=[end($commands)];
    if (getenv('ACERCA_FLOW506_TEST')==='1') $commands[]=[PHP_BINARY, 'vendor/phpunit/phpunit/phpunit', '-c', $base.'/phpunit.xml', '--colors=never', '--do-not-cache-result', 'tests/Postgres/FirstAttendancePostgresTest.php'];
    $success = true;
    foreach ($commands as $command) {
        $process = new Process($command, $root, $settings, null, 300);
        $process->run(function ($type, $buffer) use ($emit) { $emit($buffer); });
        $success = $process->isSuccessful() && $success;
    }
    $exit = $success ? 0 : 1;
} finally {
    $pdo = $provision = null;
    if ($started) {
        // Recheck ownership before deleting this activity's database or stopping its instance.
        if (! $admin || realpath($admin->query('SHOW data_directory')->fetchColumn()) !== realpath($data)
            || $admin->query('SELECT system_identifier::text FROM pg_control_system()')->fetchColumn() !== $system) {
            throw new RuntimeException('Cleanup refused: cluster identity could not be verified.');
        }
        $admin->exec('DROP DATABASE IF EXISTS '.$database.' WITH (FORCE)');
        $admin = null;
        $run([$bin.'pg_ctl.exe', '-D', $data, '-m', 'fast', '-w', '-t', '30', 'stop']);
        $emit("Cleanup: dedicated database dropped and verified cluster stopped.\n");
    }
    $resolved = str_replace('\\', '/', realpath($base));
    $expected = str_replace('\\', '/', realpath(sys_get_temp_dir())).'/acerca-'.$scope.'-pg-'.$nonce;
    if ($resolved !== $expected || is_file($data.'/postmaster.pid')) throw new RuntimeException('Cleanup target is not the stopped dedicated cluster.');
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($iterator as $item) {
        if ($item->isLink()) throw new RuntimeException('Refusing a symlink in disposable cluster cleanup.');
        $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
    }
    rmdir($base);
    $emit('Cleanup: temporary directory removed; exists='.(file_exists($base) ? 'yes' : 'no').".\n");
    file_put_contents($evidence, $log);
}
exit($exit);
