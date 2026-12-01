<?php

if (! preg_match('/\Amenus_test_[a-f0-9]{12}\z/', getenv('ACERCA_MENU_TEST_SCHEMA') ?: '')) {
    throw new RuntimeException('Run this suite through tests/Support/run-menu-postgres.php only.');
}
putenv('DB_SEARCH_PATH='.getenv('ACERCA_MENU_TEST_SCHEMA'));
$_ENV['DB_SEARCH_PATH'] = $_SERVER['DB_SEARCH_PATH'] = getenv('ACERCA_MENU_TEST_SCHEMA');
require __DIR__.'/test-bootstrap.php';
