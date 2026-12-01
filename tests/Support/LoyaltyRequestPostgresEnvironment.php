<?php

namespace Tests\Support;

use Dotenv\Dotenv;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class LoyaltyRequestPostgresEnvironment
{
    public static function boot(?string $schema = null, ?string $name = null)
    {
        $root = dirname(__DIR__, 2);
        $env = Dotenv::parse(file_get_contents($root.'/.env'));
        foreach (['APP_ENV' => 'local', 'DB_CONNECTION' => 'pgsql', 'DB_HOST' => '127.0.0.1',
            'DB_PORT' => '5432', 'DB_DATABASE' => 'acerca_loyalty_dev', 'DB_USERNAME' => 'acerca_loyalty_dev'] as $key => $value) {
            if (($env[$key] ?? null) !== $value) {
                throw new RuntimeException('Experimental PostgreSQL environment required: '.$key);
            }
        }
        if (! empty($env['DB_URL']) || ($schema !== null && ! preg_match('/\Aloyalty_requests_test_[a-f0-9]{12}\z/', $schema))) {
            throw new RuntimeException('Unsafe test connection or schema.');
        }
        foreach (array_merge($env, ['APP_ENV' => 'testing', 'DB_URL' => '',
            'APP_CONFIG_CACHE' => sys_get_temp_dir().'/loyalty-requests-no-config-'.getmypid().'.php',
            'APP_ROUTES_CACHE' => sys_get_temp_dir().'/loyalty-requests-no-routes-'.getmypid().'.php',
            'NOTIFICATIONS_EMAIL_ENABLED' => 'false', 'NOTIFICATIONS_INTERNAL_ENABLED' => 'false', 'TELEGRAM_ENABLED' => 'false',
            'SESSION_DRIVER' => 'array', 'CACHE_STORE' => 'array', 'QUEUE_CONNECTION' => 'sync', 'MAIL_MAILER' => 'array']) as $key => $value) {
            putenv($key.'='.$value);
            $_ENV[$key] = $_SERVER[$key] = $value;
        }
        if (is_file(getenv('APP_CONFIG_CACHE')) || is_file(getenv('APP_ROUTES_CACHE'))) {
            throw new RuntimeException('Unexpected cached configuration.');
        }
        $app = require $root.'/bootstrap/app.php';
        $app->make(Kernel::class)->bootstrap();
        config(['database.default' => 'pgsql', 'database.connections.pgsql.search_path' => $schema ?? 'public',
            'database.connections.pgsql.application_name' => $name ?? 'loyalty_requests_tests']);
        DB::purge('pgsql');
        $identity = DB::selectOne('SELECT current_database() AS db, current_user AS role, inet_server_addr() AS host, inet_server_port() AS port');
        if ($identity->db !== 'acerca_loyalty_dev' || $identity->role !== 'acerca_loyalty_dev'
            || $identity->host !== '127.0.0.1' || $identity->port !== 5432) {
            throw new RuntimeException('Unexpected effective PostgreSQL connection.');
        }

        return $app;
    }
}
