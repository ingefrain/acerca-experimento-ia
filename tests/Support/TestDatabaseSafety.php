<?php

namespace Tests\Support;

use Illuminate\Database\Connectors\ConnectionFactory;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use RuntimeException;

final class TestDatabaseSafety
{
    public static function assertConnection(array $config): void
    {
        if (! empty($config['url']) || ! empty($config['read']) || ! empty($config['write'])) {
            throw new RuntimeException('Test database URLs and read/write overrides are forbidden.');
        }
        if (getenv('ACERCA_PG18_LINUX_MANIFEST')) {
            Pg18LinuxEnvironment::assertConnection($config);
            return;
        }
        if (getenv('DA01A_PG_MANIFEST') || getenv('DA01B_PG_MANIFEST') || getenv('LABOR502_PG_MANIFEST')) {
            Da01aPostgresEnvironment::assertConnection($config);
            return;
        }
        if (($config['driver'] ?? '') === 'pgsql' && getenv('DEMO_PG_TEST_DIR')) {
            $dir = realpath(getenv('DEMO_PG_TEST_DIR'));
            if (! $dir || ! str_starts_with(str_replace('\\', '/', $dir), str_replace('\\', '/', realpath(sys_get_temp_dir())).'/acerca-demo-pg-')
                || ($config['database'] ?? '') !== 'acerca_sandbox' || ($config['username'] ?? '') !== 'demo_test'
                || ($config['host'] ?? '') !== '127.0.0.1' || (string) ($config['port'] ?? '') !== '55439'
                || ($config['search_path'] ?? 'public') !== 'public') {
                throw new RuntimeException('Demo laboratory identity rejected.');
            }

            return;
        }
        if (getenv('ACERCA_BILLING_LAB') === '1') {
            if (($config['driver'] ?? '') !== 'pgsql'
                || ($config['database'] ?? '') !== 'acerca_billing_lab'
                || ($config['username'] ?? '') !== 'acerca_billing_lab_runner'
                || ($config['host'] ?? '') !== '127.0.0.1'
                || (string) ($config['port'] ?? '') !== '5432'
                || ! preg_match('/\Abilling_test_[a-f0-9]{12}\z/', $config['search_path'] ?? '')) {
                throw new RuntimeException('Billing laboratory connection rejected.');
            }

            return;
        }
        if (($config['driver'] ?? '') === 'sqlite' && ($config['database'] ?? '') === ':memory:') {
            return;
        }
        if (($config['driver'] ?? '') === 'pgsql'
            && ($config['database'] ?? '') === 'acerca_test'
            && ($config['username'] ?? '') === 'acerca_test_runner'
            && in_array($config['host'] ?? '', ['127.0.0.1', 'localhost', '::1'], true)
            && preg_match('/\A(?:public|(?:agenda|loyalty|billing|menus)_test_[a-f0-9]{12})\z/', $config['search_path'] ?? 'public')) {
            return;
        }
        throw new RuntimeException('Unsafe test database connection rejected before opening PDO.');
    }

    public static function install($app): void
    {
        if (! $app->environment('testing')) {
            throw new RuntimeException('Tests require APP_ENV=testing.');
        }
        $manager = $app->make('db');
        foreach (['sqlite', 'pgsql', 'mysql', 'mariadb', 'sqlsrv'] as $driver) {
            $manager->extend($driver, function ($config, $name) use ($app) {
                self::assertConnection($config);
                $connection = (new ConnectionFactory($app))->make($config, $name);
                if (getenv('ACERCA_PG18_LINUX_MANIFEST')) {
                    Pg18LinuxEnvironment::verify($connection->getPdo());
                }
                if (getenv('DA01A_PG_MANIFEST') || getenv('DA01B_PG_MANIFEST') || getenv('LABOR502_PG_MANIFEST')) {
                    Da01aPostgresEnvironment::verify($connection->getPdo());
                }
                if (($config['driver'] ?? '') === 'pgsql' && getenv('DEMO_PG_TEST_DIR')) {
                    $pdo = $connection->getPdo();
                    $actual = $pdo->query('SHOW data_directory')->fetchColumn();
                    $identity = $pdo->query('SELECT current_database() db,current_user role,inet_server_port() port,inet_server_addr() host')->fetch(\PDO::FETCH_ASSOC);
                    if (realpath($actual) !== realpath(getenv('DEMO_PG_TEST_DIR')) || $identity['db'] !== 'acerca_sandbox' || $identity['role'] !== 'demo_test' || (int) $identity['port'] !== 55439 || $identity['host'] !== '127.0.0.1') {
                        throw new RuntimeException('Wrong effective demo cluster.');
                    }
                }

                return $connection;
            });
        }
        self::assertConnection(config('database.connections.'.config('database.default')));
        if (getenv('ACERCA_OFFLINE_AUDIT') === '1') {
            Http::preventStrayRequests();
            Mail::fake();
        }
        if (getenv('ACERCA_BILLING_LAB') === '1') {
            $identity = $manager->selectOne('SELECT current_database() db, current_user role, inet_server_addr() host');
            if ($identity->db !== 'acerca_billing_lab' || $identity->role !== 'acerca_billing_lab_runner' || $identity->host !== '127.0.0.1') {
                throw new RuntimeException('Unexpected effective laboratory identity.');
            }
            $manager->statement("SET lock_timeout = '5s'");
            $manager->statement("SET statement_timeout = '60s'");
            Http::preventStrayRequests();
            Mail::fake();
            // Let notification jobs be tested; email is intercepted above and
            // any non-faked HTTP transport is rejected before network access.
        }
    }
}
