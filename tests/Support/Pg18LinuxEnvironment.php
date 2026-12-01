<?php

namespace Tests\Support;

use PDO;
use RuntimeException;

/** Fixed, explicit rehearsal identity. Never falls back to a commercial connection. */
final class Pg18LinuxEnvironment
{
    private const BASE = '/var/lib/acerca-pg18-ensayo/20261128-a8f689eb/synthetic';
    private const SOCKET = '/var/lib/postgresql/acerca18lab-socket';
    private const DATA = '/var/lib/postgresql/18/acerca18lab';

    public static function manifest(): array
    {
        $path = getenv('ACERCA_PG18_LINUX_MANIFEST');
        if (is_string($path) && preg_match('~^/var/lib/acerca-validation/lab-([a-f0-9]{12})/manifest\.json$~', $path, $match)) {
            if (PHP_OS_FAMILY !== 'Linux' || realpath($path) !== $path || is_link($path)
                || fileowner($path) !== 0 || (fileperms($path) & 0022) !== 0) {
                throw new RuntimeException('Disposable Linux manifest rejected.');
            }
            $m=json_decode(file_get_contents($path),true,flags:JSON_THROW_ON_ERROR);
            $base=dirname($path); $id=$match[1];
            if (($m['database']??'')!=='review_'.$id || ($m['username']??'')!=='review_'.$id
                || ($m['data_directory']??'')!==$base.'/data' || ($m['socket']??'')!==$base.'/socket'
                || ($m['port']??0)!==55447 || !preg_match('/\A[0-9]+\z/',$m['system_identifier']??'')
                || in_array($m['system_identifier'],['7713375203429548155','7713359665554230255','7608365121929469401'],true)) {
                throw new RuntimeException('Disposable Linux identity rejected.');
            }
            return $m;
        }
        if (PHP_OS_FAMILY !== 'Linux' || $path !== self::BASE.'/manifest.json'
            || realpath($path) !== $path || is_link($path) || fileowner($path) !== 0
            || (fileperms($path) & 0022) !== 0) {
            throw new RuntimeException('Private Linux laboratory manifest rejected.');
        }
        $m = json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
        if (($m['database'] ?? '') !== 'acerca18_synthetic' || ($m['username'] ?? '') !== 'acerca18_test'
            || ($m['data_directory'] ?? '') !== self::DATA || ($m['socket'] ?? '') !== self::SOCKET
            || ($m['port'] ?? 0) !== 5433 || ($m['system_identifier'] ?? '') !== '7713359665554230255') {
            throw new RuntimeException('Private Linux laboratory identity rejected.');
        }
        return $m;
    }

    public static function assertConnection(array $c): void
    {
        $m=self::manifest();
        if (($c['driver'] ?? '') !== 'pgsql' || ($c['host'] ?? '') !== $m['socket']
            || (string) ($c['port'] ?? '') !== (string)$m['port'] || ($c['database'] ?? '') !== $m['database']
            || ($c['username'] ?? '') !== $m['username'] || ($c['search_path'] ?? '') !== 'public'
            || ! empty($c['password']) || ! empty($c['url']) || ! empty($c['read']) || ! empty($c['write'])) {
            throw new RuntimeException('Unsafe Linux laboratory connection rejected before PDO.');
        }
    }

    public static function verify(PDO $pdo): array
    {
        $m = self::manifest();
        $r = $pdo->query("SELECT current_database() db,current_user role,current_schema() schema,
            inet_server_addr() host,inet_server_port() tcp_port,current_setting('port') port,
            current_setting('server_version_num') server_version_num,
            r.rolsuper,r.rolcreatedb,r.rolcreaterole,r.rolreplication,r.rolbypassrls,
            g.data_directory,g.system_identifier
            FROM pg_roles r CROSS JOIN da01a_guard.identity() g WHERE r.rolname=current_user")->fetch(PDO::FETCH_ASSOC);
        if ($r['db'] !== $m['database'] || $r['role'] !== $m['username'] || $r['schema'] !== 'public'
            || $r['host'] !== null || $r['tcp_port'] !== null || (int) $r['port'] !== $m['port']
            || (int) $r['server_version_num'] !== 180007 || $r['data_directory'] !== $m['data_directory']
            || $r['system_identifier'] !== $m['system_identifier']) {
            throw new RuntimeException('Wrong effective Linux laboratory.');
        }
        foreach (['rolsuper','rolcreatedb','rolcreaterole','rolreplication','rolbypassrls'] as $key) {
            if (! in_array($r[$key], [false,'f',0,'0'], true)) {
                throw new RuntimeException('Excessive laboratory role privileges.');
            }
        }
        $pdo->exec("SET lock_timeout='12s'; SET statement_timeout='45s'");
        return $r;
    }
}
