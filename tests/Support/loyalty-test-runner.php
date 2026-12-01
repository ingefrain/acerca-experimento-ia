<?php

$directory = sys_get_temp_dir().'/acerca-loyalty-'.bin2hex(random_bytes(8));
mkdir($directory);
$database = $directory.'/tests.sqlite';
$backup = $directory.'/before-migrations.sqlite';
$pdo = new PDO('sqlite:'.$database);
$pdo->exec('PRAGMA user_version = 0');
$pdo = null;
if (! copy($database, $backup) || hash_file('sha256', $database) !== hash_file('sha256', $backup)) {
    throw new RuntimeException('Test database backup failed. No migrations authorized.');
}
$check = new PDO('sqlite:'.$backup);
if ($check->query('PRAGMA integrity_check')->fetchColumn() !== 'ok' || $check->query("SELECT count(*) FROM sqlite_master WHERE type='table'")->fetchColumn() != 0) {
    throw new RuntimeException('Invalid test database backup.');
}
$check = null;
foreach (['APP_ENV' => 'testing', 'APP_CONFIG_CACHE' => $directory.'/no-config-cache.php', 'APP_ROUTES_CACHE' => $directory.'/no-routes-cache.php', 'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => $database, 'DB_URL' => '', 'DB_FOREIGN_KEYS' => 'true'] as $key => $value) {
    putenv($key.'='.$value);
    $_ENV[$key] = $value;
    $_SERVER[$key] = $value;
}
echo "Verified empty test database backup: $backup\nSHA256: ".hash_file('sha256', $backup)."\n";
$argv = ['phpunit', '--configuration', getcwd().'/phpunit.xml', '--filter', 'LoyaltyFoundationTest|LoyaltyManagementTest|LoyaltyOperationsTest|LoyaltyFixturesTest|LoyaltyPublicPortalTest|SaasDemoTest|ContractedModulesTest|LoyaltyCommercialTest|LoyaltyServiceCatalogTest|SaasBillingTest|CommercialCatalogTest|CommercialNormalizationTest|CheckoutReconciliationTest|PublicPagesAndQrTest'];
$_SERVER['argv'] = $argv;
if ($filter = getenv('LOYALTY_TEST_FILTER')) {
    $argv[count($argv) - 1] = $filter;
    $_SERVER['argv'] = $argv;
}
$_SERVER['argc'] = count($argv);
require getcwd().'/vendor/phpunit/phpunit/phpunit';
