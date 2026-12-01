<?php
namespace App\Attendance;

/** Local development or a separately enabled, exact DEMO identity. No production opt-in. */
final class LaborRuntime
{
    public static function allowed(): bool
    {
        $host=strtolower((string)parse_url((string)config('app.url'),PHP_URL_HOST));
        $c=config('database.connections.'.config('database.default'),[]);
        if($host==='acerca.mx'||str_ends_with($host,'.acerca.mx')||($c['database']??'')==='acerca_prod')return false;
        if(app()->environment(['local','testing']))return true;
        return config('attendance.demo_enabled')===true
            && config('acerca.site_mode')==='demo' && config('app.url')==='https://acerca.efra.biz'
            && ($c['driver']??'')==='pgsql' && ($c['database']??'')==='acerca_sandbox'
            && ($c['username']??'')==='acerca_sandbox' && (string)($c['port']??'')==='5434'
            && empty($c['url']) && empty($c['read']) && empty($c['write']);
    }
}
