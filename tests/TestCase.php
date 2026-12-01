<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function assertIsolatedDatabase(): void
    {
        \Tests\Support\TestDatabaseSafety::assertConnection(\Illuminate\Support\Facades\DB::connection()->getConfig());
        $this->addToAssertionCount(1);
    }
    public function createApplication()
    {
        // Opt-in runner owns a fresh, isolated experimental schema; never public.
        if ($schema = getenv('ACERCA_TRIAL_REGRESSION_SCHEMA')) {
            $app = \Tests\Support\LoyaltyRequestPostgresEnvironment::boot($schema);
            if (\Illuminate\Support\Facades\DB::selectOne('SELECT current_schema() AS name')->name !== $schema) {
                throw new \RuntimeException('Isolated regression schema is unavailable.');
            }
            \Illuminate\Support\Facades\Http::preventStrayRequests();
            return $app;
        }
        // Application caches can contain the development database and bypass PHPUnit's environment.
        foreach (['APP_CONFIG_CACHE' => 'config', 'APP_ROUTES_CACHE' => 'routes'] as $key => $kind) {
            $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.'acerca-testing-no-'.$kind.'-'.getmypid().'.php';
            if (is_file($path)) {
                throw new \RuntimeException('Unexpected application cache in the isolated test path.');
            }
            putenv($key.'='.$path);
            $_ENV[$key] = $path;
            $_SERVER[$key] = $path;
        }
        $compiledViews = sys_get_temp_dir().DIRECTORY_SEPARATOR.'acerca-testing-views-'.getmypid();
        if (! is_dir($compiledViews)) {
            mkdir($compiledViews, 0777, true);
        }

        putenv('VIEW_COMPILED_PATH='.$compiledViews);
        $_ENV['VIEW_COMPILED_PATH'] = $compiledViews;
        $_SERVER['VIEW_COMPILED_PATH'] = $compiledViews;

        $app = parent::createApplication();
        if ($schema = getenv('ACERCA_SEO_TEST_SCHEMA')) {
            if (!preg_match('/\Aagenda_test_[a-f0-9]{12}\z/', $schema)
                || config('database.default') !== 'pgsql') {
                throw new \RuntimeException('Invalid isolated SEO test schema.');
            }
            config(['database.connections.pgsql.search_path' => $schema]);
            \Illuminate\Support\Facades\DB::purge('pgsql');
        }
        \Tests\Support\TestDatabaseSafety::install($app);
        if ($schema) {
            $identity = \Illuminate\Support\Facades\DB::selectOne('SELECT current_database() AS db, current_user AS role, current_schema() AS schema, inet_server_addr() AS host, inet_server_port() AS port');
            if ($identity->db !== 'acerca_test' || $identity->role !== 'acerca_test_runner'
                || $identity->schema !== $schema || $identity->host !== '127.0.0.1' || $identity->port !== 5432) {
                throw new \RuntimeException('Unexpected effective SEO test connection.');
            }
            \Illuminate\Support\Facades\Http::preventStrayRequests();
        }
        return $app;
    }
}
