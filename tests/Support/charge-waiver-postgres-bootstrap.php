<?php

if (! preg_match('/\Abilling_test_[a-f0-9]{12}\z/', getenv('ACERCA_CHARGE_WAIVER_SCHEMA') ?: '')) {
    throw new RuntimeException('Run this suite through tests/Support/run-charge-waiver-postgres.php only.');
}
putenv('DB_SEARCH_PATH='.getenv('ACERCA_CHARGE_WAIVER_SCHEMA'));
$_ENV['DB_SEARCH_PATH'] = $_SERVER['DB_SEARCH_PATH'] = getenv('ACERCA_CHARGE_WAIVER_SCHEMA');
require __DIR__.'/test-bootstrap.php';
