<?php

namespace App\Http\Controllers;

use App\Http\Requests\LoginRequest;
use App\Models\User;
use App\Security\LoginAttemptLimiter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class AuthController extends Controller
{
    public function create(): View
    {
        return view('auth.login', ['email' => '']);
    }

    public function store(LoginRequest $request, LoginAttemptLimiter $loginAttemptLimiter, \App\Identity\LoginIdentityResolver $resolver): Response
    {
        $account = $resolver->resolve($request);
        $identity = $resolver->fingerprint($request);
        $keys = $loginAttemptLimiter->keysFor($identity, (string) $request->ip());
        $accountKey = $account ? 'auth:account:'.hash_hmac('sha256', $account->id.'|'.$request->ip(), config('app.key')) : null;
        $accountWait = $accountKey && \Illuminate\Support\Facades\RateLimiter::tooManyAttempts($accountKey,5)
            ? \Illuminate\Support\Facades\RateLimiter::availableIn($accountKey) : 0;

        if ($retryAfter = max($loginAttemptLimiter->retryAfter($keys) ?? 0, $accountWait)) {
            return response()->view('auth.login', [
                'email' => (string) $request->input('email'),
                'lockedOut' => true,
                'retryAfter' => $retryAfter,
            ], 429)
                ->header('Retry-After', (string) $retryAfter)
                ->header('Cache-Control', 'private, no-store');
        }

        $remember = $request->boolean('remember');
        $internal = $account && ($account->is_super_admin || $account->isCommercialExecutive());
        Auth::guard()->setRememberDuration(($internal ? 30 : 90) * 24 * 60);

        if (! $account) \Illuminate\Support\Facades\Hash::check((string)$request->input('password'), '$2y$12$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi.');
        if (! $account || ! Auth::attempt(['id'=>$account->id,'password'=>$request->input('password'),'is_active' => true, 'activation_pending' => false], $remember)) {
            $attempts = $loginAttemptLimiter->recordFailure($keys);
            if ($accountKey) \Illuminate\Support\Facades\RateLimiter::hit($accountKey,60);

            Log::notice('Authentication attempt failed for login.', [
                'identity_ip_fingerprint' => $keys['identity_ip_fingerprint'],
                'ip_fingerprint' => $keys['ip_fingerprint'],
                ...$attempts,
            ]);

            throw ValidationException::withMessages(['email' => 'Las credenciales no son válidas.']);
        }

        $loginAttemptLimiter->clearIdentityIp($keys);
        if ($accountKey) \Illuminate\Support\Facades\RateLimiter::clear($accountKey);
        $request->session()->regenerate();
        $request->session()->put('password_hash_'.Auth::getDefaultDriver(), $request->user()->getAuthPassword());
        $request->session()->put('credential_version',(int)($request->user()->credential_version ?? 1));
        if ($resolver->organizationId) $request->session()->put('employee_organization_id',$resolver->organizationId);
        if ($request->session()->has('identity_invitation_token')) return redirect()->route('identity.invitation.resume');

        if (app(\App\Attendance\EmployeeAccess::class)->personalLanding($request->user())) {
            $request->session()->forget('url.intended');
            return redirect()->route('employee.home');
        }

        if ($request->user()->isCommercialExecutive()) {
            $request->session()->forget('url.intended');

            return redirect()->route('admin.clients.index');
        }
        if (!app(\App\Attendance\EmployeeAccess::class)->hasAdministration($request->user()) && \App\Attendance\LaborControl::navigation($request->user())) {
            $request->session()->forget('url.intended');
            return redirect()->route('labor.flow.hub');
        }
        if ($request->user()->auth_identity_mode==='personal' && \App\Identity\IdentitySupport::enabled()
            && ! app(\App\Attendance\EmployeeAccess::class)->hasAdministration($request->user())) {
            return redirect()->route('identity.account');
        }
        if (! $request->user()->is_super_admin && ! $request->user()->welcome_seen_at) {
            $request->session()->forget('url.intended');

            return redirect()->route('admin.welcome.show');
        }

        return redirect()->intended(route($request->user()->is_super_admin ? 'admin.smart-links.index' : 'admin.dashboard'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
