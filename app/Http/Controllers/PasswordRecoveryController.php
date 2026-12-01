<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Throwable;

class PasswordRecoveryController extends Controller
{
    public function request()
    {
        return response()->view('auth.forgot-password')->withHeaders($this->headers());
    }

    public function email(Request $request)
    {
        $data = $request->validate(['email' => ['required', 'email', 'max:255']]);
        $email = $this->canonicalEmail($data['email']);
        try {
            $account=User::where('email',$email)->first();
            if ($account?->auth_identity_mode==='personal') {
                if (\App\Identity\IdentitySupport::enabled()) app(\App\Identity\AccountRecovery::class)->email($email);
            } else {
                Password::sendResetLink(['email' => $email, 'is_active' => true, 'activation_pending' => false]);
            }
        } catch (Throwable) {
            // Transport details can contain recipients or recovery URLs.
            Log::warning('auth.password_recovery', ['result' => 'delivery_failed']);
        }

        return back()->with('status', 'Si la cuenta puede recuperar su acceso, recibirás un enlace temporal por correo.')->withHeaders($this->headers());
    }

    public function show(Request $request, string $token)
    {
        return response()->view('auth.reset-password', ['token' => $token, 'email' => (string) $request->query('email', '')])->withHeaders($this->headers());
    }

    public function reset(Request $request)
    {
        $data = $request->validate([
            'token' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'password' => \App\Security\AccountPasswordRules::rules(),
        ]);
        $data['email'] = $this->canonicalEmail($data['email']);
        $status = DB::transaction(function () use ($data) {
            // T-B05: User -> token matches personal changes and recovery; legacy accounts keep the broker.
            $account=User::where('email',$data['email'])->lockForUpdate()->first();
            if ($account?->auth_identity_mode==='personal') return Password::INVALID_TOKEN;
            DB::table(config('auth.passwords.users.table'))->where('email', $data['email'])->lockForUpdate()->first();

            return Password::reset($data + ['is_active' => true, 'activation_pending' => false], function (User $user, string $password) {
                app(\App\Identity\AccountCredentials::class)->rotate($user,$password);
                event(new PasswordReset($user));
            });
        });
        if ($status !== Password::PASSWORD_RESET) {
            return back()->withErrors(['email' => 'El enlace no es válido o ha vencido. Solicita uno nuevo.'])->withHeaders($this->headers());
        }
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('status', 'Contraseña actualizada. Inicia sesión con tu nueva contraseña.')->withHeaders($this->headers());
    }

    private function canonicalEmail(string $email): string
    {
        return User::whereRaw('LOWER(email) = ?', [mb_strtolower(trim($email))])->value('email') ?? mb_strtolower(trim($email));
    }

    private function headers(): array
    {
        return ['Cache-Control' => 'no-store, private', 'Referrer-Policy' => 'no-referrer', 'X-Robots-Tag' => 'noindex, nofollow'];
    }
}
