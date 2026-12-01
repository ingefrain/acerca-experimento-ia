<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class CheckCredentialVersion
{
    public function handle(Request $request, Closure $next)
    {
        if ($account=$request->user()) {
            $user=$account->fresh();
            if ($user && array_key_exists('credential_version',$user->getAttributes())) {
                $version=$request->session()->get('credential_version');
                $previousHash=$request->session()->get('password_hash_web');
                // AuthenticateSession accepts its current HMAC and the original raw hash.
                $hashMatches=is_string($previousHash) && (hash_equals($user->getAuthPassword(),$previousHash)
                    || hash_equals(Auth::guard()->hashPasswordForCookie($user->getAuthPassword()),$previousHash));
                $legacyUnchanged=$user->auth_identity_mode==='legacy' && $user->credential_version===1
                    && ($previousHash===null || $hashMatches);
                $adopt=$version===null && ($legacyUnchanged || Auth::viaRemember());
                if (! $adopt && (int)$version!==$user->credential_version) {
                    Auth::logout(); $request->session()->invalidate(); $request->session()->regenerateToken();
                    return redirect()->route('login')->withHeaders(['Cache-Control'=>'private, no-store']);
                }
                if ($adopt) $request->session()->put('credential_version',$user->credential_version);
                Auth::guard()->setUser($user);
            }
        }
        return $next($request);
    }
}
