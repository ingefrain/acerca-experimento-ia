<?php
namespace App\Attendance;

use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Explicit opt-in provisioning boundary. Never infers a demo from APP_ENV alone. */
final class DemoEnvironment
{
    public static function validate(array $m): void
    {
        $fail = fn () => throw new RuntimeException('Destino de demostración rechazado.');
        $c = config('database.connections.'.config('database.default'));
        $host = strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST));
        if ($host === 'acerca.mx' || str_ends_with($host, '.acerca.mx') || ($c['database'] ?? '') === 'acerca_prod'
            || !empty($c['url']) || !empty($c['read']) || !empty($c['write'])) $fail();
        if (($m['format'] ?? null) !== 1 || ($m['scenario'] ?? '') !== 'constructora-horizonte'
            || !preg_match('/\A[a-f0-9]{12}\z/', $m['id'] ?? '') || ($m['url'] ?? '') !== config('app.url')
            || strlen($m['password'] ?? '') < 20) $fail();
        if (($m['mode'] ?? '') === 'memory' && app()->environment('testing')) {
            if ($c['driver'] !== 'sqlite' || $c['database'] !== ':memory:' || $host !== 'localhost') $fail();
            return;
        }
        if (($m['mode'] ?? '') === 'local') {
            $root = realpath(sys_get_temp_dir().'/acerca-review-'.$m['id']);
            if (!app()->environment('local') || !$root || is_link($root)
                || $host !== 'localhost' || $c['driver'] !== 'sqlite'
                || realpath($c['database']) !== $root.DIRECTORY_SEPARATOR.'review.sqlite'
                || is_link($c['database'])) $fail();
            $actual = DB::select('PRAGMA database_list');
            if (realpath($actual[0]->file ?? '') !== realpath($c['database'])) $fail();
            return;
        }
        // Future explicitly authorized DEMO execution; no production or development fallback.
        if (($m['mode'] ?? '') !== 'demo' || $m['url'] !== 'https://acerca.efra.biz'
            || $c['driver'] !== 'pgsql' || $c['database'] !== 'acerca_sandbox'
            || $c['username'] !== 'acerca_sandbox' || (string)$c['port'] !== '5434'
            || ($m['system_identifier'] ?? '') !== '7713375203429548155'
            || ($c['search_path'] ?? '') !== 'public') $fail();
        $r=DB::selectOne("SELECT current_database() db,current_user role,current_setting('port') port,
            current_setting('server_version_num') version,system_identifier::text id FROM pg_control_system()");
        if ($r->db !== 'acerca_sandbox' || $r->role !== 'acerca_sandbox' || $r->port !== '5434'
            || $r->version !== '180007' || $r->id !== $m['system_identifier']) $fail();
    }

    public static function offline(): void
    {
        \Illuminate\Support\Facades\Http::preventStrayRequests();
        \Illuminate\Support\Facades\Mail::fake();
        \Illuminate\Support\Facades\Notification::fake();
        config(['mail.default'=>'array','queue.default'=>'null','notifications.email_enabled'=>false,
            'notifications.internal_enabled'=>false,'notifications.telegram.enabled'=>false]);
    }

    public static function flags(array $orgs): void
    {
        config(['identity.enabled'=>true,'attendance.organization_ids'=>$orgs]);
        foreach (['enabled','labor_enabled','portal_enabled','privacy_enabled','binding_enabled','centers_enabled','marking_enabled'] as $flag) {
            config(['attendance.'.$flag=>true]);
        }
    }
}
