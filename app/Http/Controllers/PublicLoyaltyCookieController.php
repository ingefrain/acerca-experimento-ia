<?php

namespace App\Http\Controllers;

use App\Services\LoyaltyBindings;
use App\Services\LoyaltyDeviceCookies;
use App\Services\LoyaltySelfServiceAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class PublicLoyaltyCookieController extends Controller
{
    public function start(Request $r, string $codigo, LoyaltyDeviceCookies $cookies)
    {
        $cookies->transport($r);
        $p = app(LoyaltyBindings::class)->portal($codigo);
        $nonce = bin2hex(random_bytes(32));
        $hash = hash('sha256', $nonce);
        Cache::put('loyalty_probe:'.$hash, $p->organization_id, 120);
        $payload = json_encode(['org' => $p->organization_id, 'until' => now()->addMinutes(2)->timestamp, 'nonce' => $nonce]);

        return response()->json(['status' => 'started'])->header('Cache-Control', 'private, no-store')
            ->withCookie($cookies->make($r, $p, 'probe', $payload, 2))->withCookie($cookies->forget($r, $p, 'checked'));
    }

    public function check(Request $r, string $codigo, LoyaltyDeviceCookies $cookies)
    {
        $cookies->transport($r);
        $p = app(LoyaltyBindings::class)->portal($codigo);
        $raw = $r->cookie($cookies->name('probe', $p->id));
        $probe = $cookies->payload($r, $p, 'probe');
        $rawHeader = $r->headers->get('cookie', '');
        $status = $raw === null ? (str_contains($rawHeader, $cookies->name('probe', $p->id).'=') ? 'invalid' : 'missing') : 'invalid';
        if ($probe && is_string($probe['nonce'] ?? null)) {
            $stored = Cache::pull('loyalty_probe:'.hash('sha256', $probe['nonce']));
            $status = $stored === $p->organization_id ? 'ok' : 'invalid';
        }
        $response = response()->json(['status' => $status])->header('Cache-Control', 'private, no-store')->withCookie($cookies->forget($r, $p, 'probe'));
        if ($status === 'ok') {
            $response->withCookie($cookies->make($r, $p, 'checked', json_encode(['org' => $p->organization_id, 'until' => now()->addMinutes(10)->timestamp]), 10));
        }

        return $response;
    }

    public function help(Request $r, string $codigo, LoyaltyDeviceCookies $cookies)
    {
        $cookies->transport($r);
        $page = app(LoyaltySelfServiceAccess::class)->welcome($codigo);
        abort_unless($page, 404);

        // A display hint only; browser identification never authorizes access.
        $agent = $r->userAgent() ?? '';
        $preferredBrowser = preg_match('/Firefox|FxiOS/i', $agent) ? 'firefox'
            : (preg_match('/Chrome|Chromium|CriOS|Edg/i', $agent) ? 'chromium'
                : (str_contains($agent, 'Safari/') ? 'safari' : ''));

        return response()->view('loyalty.device', ['page' => $page, 'codigo' => $codigo, 'screen' => 'help', 'preferredBrowser' => $preferredBrowser])->header('Cache-Control', 'private, no-store');
    }
}
