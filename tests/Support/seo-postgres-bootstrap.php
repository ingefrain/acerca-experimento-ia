<?php

if (!preg_match('/\Aagenda_test_[a-f0-9]{12}\z/', getenv('ACERCA_SEO_TEST_SCHEMA') ?: '')
    || getenv('ACERCA_TRIAL_REGRESSION_SCHEMA')) {
    throw new RuntimeException('Run this suite through tests/Support/run-seo-postgres.php only.');
}
require __DIR__.'/test-bootstrap.php';
