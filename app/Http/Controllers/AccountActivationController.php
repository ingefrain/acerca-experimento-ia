<?php

namespace App\Http\Controllers;

use App\Http\Requests\ActivateAccountRequest;
use App\Models\User;
use App\Services\AccountActivationService;
use Illuminate\Support\Facades\Auth;

class AccountActivationController extends Controller
{
    public function show(string $token, AccountActivationService $activations)
    {
        $activation = $activations->inspect($token);

        $unavailableReason = $activation ? null : $activations->unavailableReason($token);

        return response()->view('auth.activate', compact('activation', 'token', 'unavailableReason'), $activation ? 200 : 410)
            ->withHeaders(['Cache-Control' => 'no-store, private', 'Referrer-Policy' => 'no-referrer', 'X-Robots-Tag' => 'noindex, nofollow']);
    }

    public function store(ActivateAccountRequest $request, string $token, AccountActivationService $activations)
    {
        $activation = $activations->inspect($token);
        if (! $activation) {
            return $this->show($token, $activations);
        }
        $data = $request->validated();
        if (! $activations->consume($token, $data['email'], $data['password'])) {
            return $this->show($token, $activations);
        }

        $user = User::query()
            ->whereKey($activation->user_id)
            ->where('is_active', true)
            ->where('activation_pending', false)
            ->firstOrFail();
        $internal = $user->is_super_admin || $user->isCommercialExecutive();
        Auth::guard()->setRememberDuration(($internal ? 30 : 90) * 24 * 60);
        Auth::guard()->login($user, true);
        $request->session()->regenerate();
        $request->session()->put('password_hash_'.Auth::getDefaultDriver(), $user->getAuthPassword());
        $request->session()->put('credential_version',(int)($user->credential_version ?? 1));

        if ($user->isCommercialExecutive()) {
            $request->session()->forget('url.intended');
            $destination = route('admin.clients.index');
        } elseif (! $user->is_super_admin && ! $user->welcome_seen_at) {
            $request->session()->forget('url.intended');
            $destination = route('admin.welcome.show');
        } else {
            $destination = route($user->is_super_admin ? 'admin.smart-links.index' : 'admin.dashboard');
        }

        $response = $user->isCommercialExecutive() || (! $user->is_super_admin && ! $user->welcome_seen_at)
            ? redirect()->to($destination)
            : redirect()->intended($destination);

        return $response->with('status', 'Tu cuenta está activada y tu sesión ha iniciado.')
            ->withHeaders(['Cache-Control' => 'no-store, private', 'Referrer-Policy' => 'no-referrer']);
    }
}
