<?php

namespace App\Services;

use App\Models\LoyaltySelfServicePortal;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Cookie;

class LoyaltyDeviceCookies
{
    public function transport(Request $request): void
    {
        abort_unless($request->isSecure() || (app()->environment(['local', 'testing']) && in_array($request->getHost(), ['localhost', '127.0.0.1', '[::1]', '::1'], true)), 403);
    }

    public function name(string $kind, int $portal): string
    {
        return 'acerca_loyalty_'.$kind.'_'.$portal;
    }

    public function path(Request $request, LoyaltySelfServicePortal $portal): string
    {
        return rtrim($request->getBasePath(), '/').'/fidelizacion/negocio/'.$portal->code;
    }

    public function make(Request $r, LoyaltySelfServicePortal $p, string $kind, string $value, int $minutes = 0): Cookie
    {
        $this->transport($r);

        return cookie($this->name($kind, $p->id), $value, $minutes, $this->path($r, $p), null, $r->isSecure(), true, false, 'lax');
    }

    public function forget(Request $r, LoyaltySelfServicePortal $p, string $kind): Cookie
    {
        return $this->make($r, $p, $kind, '', -1);
    }

    public function token(Request $r, LoyaltySelfServicePortal $p): string
    {
        $v = $r->cookie($this->name('device', $p->id), '');

        return is_string($v) && preg_match('/\A[0-9a-f]{64}\z/', $v) ? $v : '';
    }

    public function payload(Request $r, LoyaltySelfServicePortal $p, string $kind): ?array
    {
        $raw = $r->cookie($this->name($kind, $p->id));
        if (! is_string($raw)) {
            return null;
        }
        $v = json_decode($raw, true);

        return is_array($v) && ($v['org'] ?? null) === $p->organization_id && is_int($v['until'] ?? null) && $v['until'] > now()->timestamp ? $v : null;
    }

    public function verified(Request $r, LoyaltySelfServicePortal $p): bool
    {
        return $this->payload($r, $p, 'checked') !== null;
    }

    public function candidate(Request $r, LoyaltySelfServicePortal $p, string $kind, int $id, int $generation = 0): array
    {
        $old = $this->payload($r, $p, 'candidate');
        if ($old && ($old['kind'] ?? null) === $kind && ($old['id'] ?? null) === $id && ($old['generation'] ?? null) === $generation) {
            return $old;
        }

        return ['org' => $p->organization_id, 'kind' => $kind, 'id' => $id, 'generation' => $generation, 'until' => now()->addMinutes(10)->timestamp, 'token' => bin2hex(random_bytes(32)), 'key' => (string) Str::uuid()];
    }
}
