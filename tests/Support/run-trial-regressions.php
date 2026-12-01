<?php
require dirname(__DIR__,2).'/vendor/autoload.php';
use Illuminate\Support\Facades\DB;
Tests\Support\LoyaltyRequestPostgresEnvironment::boot();
$config=getenv('ACERCA_TRIAL_REGRESSION_CONFIG') ?: 'phpunit.trial-regression.xml';
if (!in_array($config,['phpunit.trial-regression.xml','phpunit.featured-plans.xml','phpunit.site-identity.xml','phpunit.presence.xml'],true)) throw new RuntimeException('Unknown isolated suite');
$schema='loyalty_requests_test_'.bin2hex(random_bytes(6));
DB::statement('CREATE SCHEMA "'.$schema.'"');
try {
    $process=new Symfony\Component\Process\Process([PHP_BINARY,base_path('vendor/phpunit/phpunit/phpunit'),'-c',$config],base_path(),['ACERCA_TRIAL_REGRESSION_SCHEMA'=>$schema]);
    $process->setTimeout(600);$code=$process->run(function($type,$data){echo $data;});
} finally {
    if (DB::selectOne('SELECT current_database() AS db')->db!=='acerca_loyalty_dev') throw new RuntimeException('Unexpected database');
    DB::statement('DROP SCHEMA "'.$schema.'" CASCADE');
}
exit($code);
