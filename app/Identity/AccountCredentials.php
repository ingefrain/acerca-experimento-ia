<?php

namespace App\Identity;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

final class AccountCredentials
{
    /** Caller holds the User lock. Revocation affects authentication, never memberships/grants. */
    public function rotate(User $user, ?string $password = null): User
    {
        if ($user->email) Password::broker()->deleteToken($user);
        $fields=['remember_token'=>Str::random(60)];
        if ($password!==null) $fields['password']=$password;
        if (array_key_exists('credential_version',$user->getAttributes())) {
            $fields['credential_version']=$user->credential_version+1;
            DB::table('identity_challenges')->where('user_id',$user->id)->whereNull('used_at')->whereNull('revoked_at')->update(['revoked_at'=>now()]);
            DB::table('account_recovery_codes')->where('user_id',$user->id)->whereNull('used_at')->whereNull('revoked_at')->update(['revoked_at'=>now()]);
            DB::table('account_recovery_cases')->where('user_id',$user->id)->whereNotIn('status',['consumed','revoked'])->update(['status'=>'revoked','updated_at'=>now()]);
        }
        $user->forceFill($fields)->save();
        if (array_key_exists('credential_version',$fields)) IdentitySupport::audit('credentials_rotated',$user->id,$user->id);
        if (config('session.driver')==='database' && (! config('session.connection') || config('session.connection')===config('database.default'))) {
            DB::table(config('session.table','sessions'))->where('user_id',$user->id)->delete();
        }
        return $user;
    }

    public static function keepCurrentSession(\Illuminate\Http\Request $request, User $user): void
    {
        \Illuminate\Support\Facades\Auth::guard()->setUser($user);
        $request->session()->regenerate();
        $request->session()->put('password_hash_web',$user->getAuthPassword());
        $request->session()->put('credential_version',(int)($user->credential_version ?? 1));
    }
}
