<?php
namespace App\Support;
class PublicHttpsUrl
{
    public static function valid(?string $url): bool
    {
        if (! $url || ! filter_var($url, FILTER_VALIDATE_URL)) return false;
        $parts = parse_url($url);
        $host = strtolower(trim($parts['host'] ?? '', '[]'));
        if (($parts['scheme'] ?? '') !== 'https' || isset($parts['user']) || isset($parts['pass']) || ! $host) return false;
        if (str_starts_with($host, '::ffff:') || preg_match('/^[0-9.]+$/', $host) && ! filter_var($host, FILTER_VALIDATE_IP)) return false;
        if (filter_var($host, FILTER_VALIDATE_IP)) return (bool) filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
        return str_contains($host, '.') && ! preg_match('/(^localhost$|\.(localhost|local|internal|test)$)/', $host)
            && (bool) filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME);
    }
}
