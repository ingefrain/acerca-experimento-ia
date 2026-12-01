<?php

namespace Tests\Support;

use PDO;
use RuntimeException;

/** Opt-in guard for a newly initialized, disposable DA-01A cluster. */
final class Da01aPostgresEnvironment
{
    public static function increment(): string
    {
        if (count(array_filter([getenv('DA01A_PG_MANIFEST'),getenv('DA01B_PG_MANIFEST'),getenv('LABOR502_PG_MANIFEST')])) > 1) throw new RuntimeException('Ambiguous laboratory manifests.');
        return getenv('LABOR502_PG_MANIFEST') ? '502' : (getenv('DA01B_PG_MANIFEST') ? 'b' : 'a');
    }
    public static function port(): int { return match(self::increment()) { '502'=>55443, 'b'=>55442, default=>55441 };  }

    public static function manifest(): array
    {
        if (getenv('ACERCA_PG18_LINUX_MANIFEST')) return Pg18LinuxEnvironment::manifest();
        $scope = self::increment()==='502' ? 'labor502' : 'da01'.self::increment();
        $path = realpath(getenv(strtoupper($scope).'_PG_MANIFEST') ?: '');
        $temp = str_replace('\\', '/', realpath(sys_get_temp_dir()));
        if (! $path || ! preg_match('~^'.preg_quote($temp, '~').'/acerca-'.$scope.'-pg-([a-f0-9]{12})/manifest\.json$~i', str_replace('\\', '/', $path), $match)) {
            throw new RuntimeException('DA-01A manifest must belong to its dedicated temporary cluster.');
        }
        $manifest = json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
        $suffix = $match[1];
        if (($manifest['database'] ?? '') !== 'acerca_'.$scope.'_test_'.$suffix
            || ($manifest['username'] ?? '') !== $scope.'_runner_'.$suffix
            || realpath($manifest['data_directory'] ?? '') !== realpath(dirname($path).'/data')
            || ! preg_match('/\A[0-9]+\z/', $manifest['system_identifier'] ?? '')) {
            throw new RuntimeException('DA-01A manifest identity rejected.');
        }
        return $manifest;
    }

    public static function assertConnection(array $config): void
    {
        if (getenv('ACERCA_PG18_LINUX_MANIFEST')) {
            Pg18LinuxEnvironment::assertConnection($config);
            return;
        }
        $m = self::manifest();
        if (($config['driver'] ?? '') !== 'pgsql' || ($config['host'] ?? '') !== '127.0.0.1'
            || (int) ($config['port'] ?? 0) !== self::port()
            || ($config['database'] ?? '') !== $m['database'] || ($config['username'] ?? '') !== $m['username']
            || ($config['search_path'] ?? '') !== 'public'
            || ! empty($config['url']) || ! empty($config['read']) || ! empty($config['write'])) {
            throw new RuntimeException('Unsafe DA-01A connection rejected before opening PDO.');
        }
    }

    public static function verify(PDO $pdo): array
    {
        if (getenv('ACERCA_PG18_LINUX_MANIFEST')) return Pg18LinuxEnvironment::verify($pdo);
        $m = self::manifest();
        $row = $pdo->query('SELECT current_database() db, current_user role, current_schema() schema,
            inet_server_addr() host, inet_server_port() port, version() version,
            r.rolsuper, r.rolcreatedb, r.rolcreaterole, r.rolreplication, r.rolbypassrls,
            g.data_directory, g.system_identifier
            FROM pg_roles r CROSS JOIN da01a_guard.identity() g WHERE r.rolname = current_user')->fetch(PDO::FETCH_ASSOC);
        if ($row['db'] !== $m['database'] || $row['role'] !== $m['username'] || $row['schema'] !== 'public'
            || $row['host'] !== '127.0.0.1' || (int) $row['port'] !== self::port()
            || realpath($row['data_directory']) !== realpath($m['data_directory'])
            || $row['system_identifier'] !== $m['system_identifier']) {
            throw new RuntimeException('Wrong effective DA-01A cluster.');
        }
        foreach (['rolsuper', 'rolcreatedb', 'rolcreaterole', 'rolreplication', 'rolbypassrls'] as $key) {
            if (! in_array($row[$key], [false, 'f', 0, '0'], true)) {
                throw new RuntimeException('DA-01A runner has excessive privileges.');
            }
        }
        $pdo->exec("SET lock_timeout = '12s'; SET statement_timeout = '45s'");
        return $row;
    }
}
