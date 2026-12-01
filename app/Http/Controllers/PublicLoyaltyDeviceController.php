<?php

namespace App\Http\Controllers;

use App\Models\LoyaltySelfServicePortal;
use App\Services\LoyaltyBindings;
use App\Services\LoyaltyCardPresentation;
use App\Services\LoyaltyConsumerDevices;
use App\Services\LoyaltyDeviceCookies;
use App\Services\LoyaltySelfServiceAccess;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class PublicLoyaltyDeviceController extends Controller
{
    public function screen(Request $r, string $codigo, string $screen = 'card', ?int $visitRequestId = null)
    {
        $cookies = app(LoyaltyDeviceCookies::class);
        $cookies->transport($r);
        $p = LoyaltySelfServicePortal::where('code', $codigo)->firstOrFail();
        $token = $cookies->token($r, $p);
        $service = app(LoyaltyConsumerDevices::class);
        $d = $service->recognize($codigo, $token, $screen !== 'forget');
        $page = $screen === 'forget' ? ['business' => $p->organization->name] : app(LoyaltySelfServiceAccess::class)->welcome($codigo);
        if (! $page) {
            return response()->view('loyalty.welcome', ['page' => null], 404)->header('Cache-Control', 'private, no-store');
        }
        $retryCandidate = null;
        if (! $d && $screen === 'renew') {
            $c = $cookies->payload($r, $p, 'candidate');
            if ($c && ($c['kind'] ?? null) === 'renew') {
                $replacement = $service->recognize($codigo, $c['token'] ?? '');
                if ($replacement && $replacement->id === ($c['id'] ?? null) && $replacement->generation === ($c['generation'] ?? -2) + 1 && $replacement->last_rotation_key === ($c['key'] ?? null)) {
                    $d = $replacement;
                    $retryCandidate = $c;
                }
            }
        }
        if (! $d) {
            $screen = 'invalid';
        }
        $candidate = null;
        if ($d && $screen !== 'forget') {
            $notice = app(LoyaltyBindings::class)->notice($p->organization);
            $r->session()->put('device_notice.'.$p->id, $notice);
            if (! app(LoyaltyBindings::class)->sameEvidence($d->binding->privacy_evidence, $notice)) {
                $screen = 'notice';
            }
        }
        if ($screen === 'card') {
            $page = app(LoyaltyCardPresentation::class)->page($d->customer, $p->organization->loyaltyProgram);
            if (! $d->last_used_at || $d->last_used_at->lte(now()->subHour())) {
                $d->forceFill(['last_used_at' => now()])->save();
            }

            $visitRequest = app(\App\Services\LoyaltyPublicVisitRequests::class)->current($d, $visitRequestId);
            $visitKey = (string) \Illuminate\Support\Str::uuid();

            return response()->view('loyalty.public', ['page' => $page, 'device' => $d, 'codigo' => $codigo, 'visitRequest' => $visitRequest, 'visitKey' => $visitKey])->withHeaders($this->headers());
        }
        if ($retryCandidate) {
            $candidate = $retryCandidate;
        }
        if (! $retryCandidate && $screen === 'renew' && $d->expires_at->lte(now()->addDays(30))) {
            $candidate = $cookies->candidate($r, $p, 'renew', $d->id, $d->generation);
        }
        $response = response()->view('loyalty.device', ['page' => $page, 'codigo' => $codigo, 'screen' => $screen, 'device' => $d, 'canRenew' => $candidate !== null])->withHeaders($this->headers());
        if ($candidate) {
            $response->withCookie($cookies->make($r, $p, 'candidate', json_encode($candidate), 10));
        }

        return $response;
    }

    public function renewForm(Request $r, string $codigo)
    {
        return $this->screen($r, $codigo, 'renew');
    }

    public function forgetForm(Request $r, string $codigo)
    {
        return $this->screen($r, $codigo, 'forget');
    }

    public function renew(Request $r, string $codigo, LoyaltyDeviceCookies $cookies, LoyaltyConsumerDevices $devices)
    {
        $cookies->transport($r);
        $p = app(LoyaltyBindings::class)->portal($codigo);
        $candidate = $cookies->payload($r, $p, 'candidate');
        abort_unless($candidate, 419);
        try {
            $d = $devices->renew($codigo, $cookies->token($r, $p), $candidate);
        } catch (ValidationException $e) {
            return redirect()->route('loyalty.device.renew', $codigo)->withErrors($e->errors());
        }

        return $this->installed($r, $p, $d, $candidate['token'], $cookies);
    }

    public function installed(Request $r, $p, $device, string $token, LoyaltyDeviceCookies $cookies)
    {
        // Absolute server expiry; a retry never restarts the 180-day lifetime.
        $cookie = $cookies->make($r, $p, 'device', $token, 1)->withExpires($device->expires_at);

        return redirect()->route('loyalty.binding.card', $p->code)->withHeaders($this->headers())->withCookie($cookie)
            ->withCookie($cookies->forget($r, $p, 'candidate'))->withCookie($cookies->forget($r, $p, 'checked'))
            ->withCookie(cookie('loyalty_binding_'.$p->id, '', -1, $cookies->path($r, $p), null, $r->isSecure(), true, false, 'lax'));
    }

    public function forget(Request $r, string $codigo, LoyaltyDeviceCookies $cookies, LoyaltyConsumerDevices $devices)
    {
        $cookies->transport($r);
        $r->validate(['confirmed' => ['required', 'accepted']]);
        $p = LoyaltySelfServicePortal::where('code', $codigo)->firstOrFail();
        $token = $cookies->token($r, $p);
        if ($token !== '') {
            $devices->forget($codigo, $token);
        }
        $response = redirect()->route('loyalty.binding.register', $codigo)->withHeaders($this->headers());
        foreach (['device', 'candidate', 'checked', 'probe'] as $kind) {
            $response->withCookie($cookies->forget($r, $p, $kind));
        }

        return $response->withCookie(cookie('loyalty_binding_'.$p->id, '', -1, $cookies->path($r, $p), null, $r->isSecure(), true, false, 'lax'));
    }

    public function notice(Request $r, string $codigo, LoyaltyDeviceCookies $cookies, LoyaltyConsumerDevices $devices)
    {
        $cookies->transport($r);
        $r->validate(['notice_reviewed' => ['required', 'accepted']]);
        $p = app(LoyaltyBindings::class)->portal($codigo);
        try {
            $devices->acknowledge($codigo, $cookies->token($r, $p), $r->session()->get('device_notice.'.$p->id, []));
        } catch (ValidationException $e) {
            return redirect()->route('loyalty.binding.card',$codigo)->withErrors($e->errors());
        }

        return redirect()->route('loyalty.binding.card',$codigo);
    }

    private function headers(): array
    {
        return ['Cache-Control' => 'private, no-store', 'X-Robots-Tag' => 'noindex, nofollow, noarchive', 'Referrer-Policy' => 'no-referrer', 'X-Content-Type-Options' => 'nosniff', 'X-Frame-Options' => 'DENY', 'Content-Security-Policy' => "frame-ancestors 'none'; base-uri 'self'; form-action 'self'"];
    }
}
