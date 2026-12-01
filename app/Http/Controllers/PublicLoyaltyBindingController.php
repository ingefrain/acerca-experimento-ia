<?php

namespace App\Http\Controllers;

use App\Services\LoyaltyBindings;
use App\Services\LoyaltyConsumerDevices;
use App\Services\LoyaltyDeviceCookies;
use App\Services\LoyaltySelfServiceAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PublicLoyaltyBindingController extends Controller
{
    private function secret(Request $request, int $portal): string
    {
        $secret = $request->cookie('loyalty_binding_'.$portal, '');

        return is_string($secret) && preg_match('/\A[0-9a-f]{64}\z/', $secret) ? $secret : '';
    }

    private function page(Request $request, string $codigo, string $screen, LoyaltyBindings $bindings)
    {
        app(LoyaltyDeviceCookies::class)->transport($request);
        $portal = $bindings->portal($codigo);
        $cookies = app(LoyaltyDeviceCookies::class);
        $device = app(LoyaltyConsumerDevices::class)->recognize($codigo, $cookies->token($request, $portal));
        if ($device) {
            return $screen === 'card' ? app(PublicLoyaltyDeviceController::class)->screen($request, $codigo) : redirect()->route('loyalty.binding.card', $codigo);
        }
        $cookiesVerified = $cookies->verified($request, $portal);
        $secret = $this->secret($request, $portal->id);
        if ($screen === 'card' && $cookies->token($request, $portal) !== '') {
            return app(PublicLoyaltyDeviceController::class)->screen($request, $codigo);
        }
        if (! $secret && $screen !== 'register') {
            return redirect()->route('loyalty.binding.register', $codigo);
        }
        $secret = $secret ?: bin2hex(random_bytes(32));
        $binding = $this->secret($request, $portal->id) ? $bindings->current($codigo, $secret, readOnly: true) : null;
        $page = app(LoyaltySelfServiceAccess::class)->welcome($codigo);
        $notice = $bindings->notice($portal->organization);
        $request->session()->put('binding_notice.'.$portal->id, $notice);
        $changed = $binding && ! $bindings->sameEvidence($binding->privacy_evidence, $notice);
        $recoverable = false;
        $candidate = $cookies->payload($request, $portal, 'candidate');
        if ($binding?->status === 'consumed' && $candidate && ($candidate['kind'] ?? null) === 'issue' && ($candidate['id'] ?? null) === $binding->id) {
            $issued = app(LoyaltyConsumerDevices::class)->recognize($codigo, $candidate['token'] ?? '');
            $recoverable = $issued && $issued->loyalty_binding_id === $binding->id;
        }
        $active = $binding?->status === 'consumed' && ! $binding->revoked_at && $binding->access_expires_at->isFuture();
        if ($screen === 'register' && ($active || $recoverable || in_array($binding?->status, ['pending', 'authorized'], true))) {
            return redirect()->route('loyalty.binding.status', $codigo);
        }
        $card = null;
        if ($screen === 'card') {
            if ($changed || ! $active) {
                return redirect()->route('loyalty.binding.status', $codigo);
            }
            $card = $bindings->card($codigo, $secret);
        }
        if ($screen === 'card' && ! $active) {
            return app(PublicLoyaltyDeviceController::class)->screen($request, $codigo);
        }
        $key = (string) Str::uuid();
        $response = response()->view('loyalty.binding', compact('page', 'codigo', 'screen', 'binding', 'changed', 'active', 'card', 'key', 'recoverable', 'cookiesVerified', 'notice'))->withHeaders([
            'Cache-Control' => 'private, no-store', 'X-Robots-Tag' => 'noindex, nofollow, noarchive',
            'Referrer-Policy' => 'no-referrer', 'X-Content-Type-Options' => 'nosniff', 'X-Frame-Options' => 'DENY',
            'Content-Security-Policy' => "default-src 'self'; style-src 'self'; img-src 'self'; script-src 'self'; base-uri 'none'; form-action 'self'; frame-ancestors 'none'",
        ]);
        if (! $this->secret($request, $portal->id)) {
            $response->withCookie(cookie('loyalty_binding_'.$portal->id, $secret, 0, $cookies->path($request, $portal),
                null, $request->isSecure() || ! app()->environment(['local', 'testing']), true, false, 'lax'));
        }

        if ($binding?->status === 'authorized') {
            $candidate = $cookies->candidate($request, $portal, 'issue', $binding->id);
            $response->withCookie($cookies->make($request, $portal, 'candidate', json_encode($candidate), 10));
        }

        return $response;
    }

    public function register(Request $request, string $codigo, LoyaltyBindings $bindings)
    {
        return $this->page($request, $codigo, 'register', $bindings);
    }

    public function status(Request $request, string $codigo, LoyaltyBindings $bindings)
    {
        if ($request->boolean('_poll')) {
            app(LoyaltyDeviceCookies::class)->transport($request);
            $portal = $bindings->portal($codigo);
            $secret = $this->secret($request, $portal->id);
            abort_unless($secret, 404);
            $binding = $bindings->current($codigo, $secret, readOnly: true);
            abort_unless($binding, 404);
            return response()->json(['id' => $binding->id, 'status' => $binding->status])->withHeaders(['Cache-Control' => 'private, no-store', 'X-Robots-Tag' => 'noindex, nofollow']);
        }

        return $this->page($request, $codigo, 'status', $bindings);
    }

    public function card(Request $request, string $codigo, LoyaltyBindings $bindings)
    {
        return $this->page($request, $codigo, 'card', $bindings);
    }

    public function submit(Request $request, string $codigo, LoyaltyBindings $bindings)
    {
        return $this->perform($request, $codigo, $bindings, 'request');
    }

    public function redeem(Request $request, string $codigo, LoyaltyBindings $bindings)
    {
        return $this->perform($request, $codigo, $bindings, 'redeem');
    }

    public function notice(Request $request, string $codigo, LoyaltyBindings $bindings)
    {
        return $this->perform($request, $codigo, $bindings, 'notice');
    }

    private function perform(Request $request, string $codigo, LoyaltyBindings $bindings, string $action)
    {
        app(LoyaltyDeviceCookies::class)->transport($request);
        $portal = $bindings->portal($codigo);
        $secret = $this->secret($request, $portal->id);
        abort_unless($secret, 419);
        try {
            if ($action === 'request') {
                if (! app(LoyaltyDeviceCookies::class)->verified($request, $portal)) {
                    return redirect()->route('loyalty.binding.register', $codigo);
                }
                $data = $request->validate(['name' => ['required', 'string', 'max:255'], 'phone' => ['required', 'string', 'max:40'], 'key' => ['required', 'uuid'], 'privacy_accepted' => ['required', 'accepted'], 'notice_version' => ['required', 'integer']], ['privacy_accepted.required' => 'Debes aceptar el aviso de privacidad para continuar.', 'privacy_accepted.accepted' => 'Debes aceptar el aviso de privacidad para continuar.', 'notice_version.required' => 'Revisa el aviso vigente antes de continuar.', 'notice_version.integer' => 'Revisa el aviso vigente antes de continuar.']);
                $shown = $request->session()->get('binding_notice.'.$portal->id, []);
                if ((int) $data['notice_version'] !== ($shown['version'] ?? null)) {
                    throw ValidationException::withMessages(['privacy' => 'El aviso cambió. Revisa la versión vigente antes de continuar.']);
                }
                $bindings->request($codigo, $secret, $request->ip(), $data['key'], $data['name'], $data['phone'], $shown, true);
            } elseif ($action === 'notice') {
                $request->validate(['notice_reviewed' => ['required', 'accepted']]);
                $bindings->acknowledge($codigo, $secret, $request->session()->get('binding_notice.'.$portal->id, []));
            } else {
                $cookies = app(LoyaltyDeviceCookies::class);
                $candidate = $cookies->payload($request, $portal, 'candidate');
                abort_unless($candidate, 419);
                $device = app(LoyaltyConsumerDevices::class)->issue($codigo, $secret, $candidate);

                return app(PublicLoyaltyDeviceController::class)->installed($request, $portal, $device, $candidate['token'], $cookies);
            }
        } catch (ValidationException $error) {
            // Do not flash proposed personal data into the server session.
            return redirect()->route($action === 'request' ? 'loyalty.binding.register' : 'loyalty.binding.status', $codigo)->withErrors($error->errors());
        }

        return redirect()->route('loyalty.binding.status', $codigo)->header('Cache-Control', 'private, no-store');
    }
}
