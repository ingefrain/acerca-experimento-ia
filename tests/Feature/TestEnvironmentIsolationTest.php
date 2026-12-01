<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

// Deliberately no database refresh, migrations, fixtures or writes.
class TestEnvironmentIsolationTest extends TestCase
{
    public function test_effective_connection_and_login_are_isolated_without_writes(): void
    {
        $this->assertFalse($this->app->configurationIsCached());
        if (config('database.default') === 'pgsql') {
            $identity = DB::selectOne('SELECT current_database() AS database, current_user AS username');
            $lab = getenv('ACERCA_BILLING_LAB') === '1';
            $manifest = (getenv('LABOR502_PG_MANIFEST') || getenv('DA01A_PG_MANIFEST') || getenv('DA01B_PG_MANIFEST') || getenv('ACERCA_PG18_LINUX_MANIFEST'))
                ? \Tests\Support\Da01aPostgresEnvironment::manifest() : null;
            $this->assertSame($manifest['database'] ?? ($lab ? 'acerca_billing_lab' : 'acerca_test'), $identity->database);
            $this->assertSame($manifest['username'] ?? ($lab ? 'acerca_billing_lab_runner' : 'acerca_test_runner'), $identity->username);
        } else {
            $this->assertSame('sqlite', DB::getDriverName());
            $this->assertSame(':memory:', DB::connection()->getDatabaseName());
            $this->assertSame(1, (int) DB::selectOne('SELECT 1 AS value')->value);
        }
        $this->get('/login')->assertOk()->assertSee('Actívalo únicamente en un dispositivo de confianza.');
    }
}
