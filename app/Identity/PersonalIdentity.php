<?php

namespace App\Identity;

use App\Models\IdentityChallenge;
use App\Models\User;
use App\Models\UserContactPoint;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class PersonalIdentity
{
    public function chooseUsername(User $actor, string $password, string $username): void
    {
        $username=IdentitySupport::username($username);
        IdentitySupport::transaction(function () use ($actor,$password,$username) {
            $user=User::whereKey($actor->id)->lockForUpdate()->firstOrFail();
            IdentitySupport::active($user); IdentitySupport::password($user,$password);
            if (($user->username && $user->username!==$username) || User::where('username',$username)->where('id','<>',$user->id)->exists()) throw ValidationException::withMessages(['username'=>'El nombre no está disponible o ya tienes uno asignado.']);
            $user->forceFill(['username'=>$username])->save();
            IdentitySupport::audit('username_assigned',$user->id,$user->id);
        },3);
    }

    public function contacts(User $actor, string $password, array $values): void
    {
        IdentitySupport::transaction(function () use ($actor,$password,$values) {
            $user=User::whereKey($actor->id)->lockForUpdate()->firstOrFail();
            IdentitySupport::active($user); IdentitySupport::password($user,$password);
            foreach (['role_email','phone'] as $kind) {
                if (! array_key_exists($kind,$values)) continue;
                $value=trim((string)$values[$kind]);
                $row=UserContactPoint::where('user_id',$user->id)->where('kind',$kind)->first();
                if ($value==='') { $row?->delete(); continue; }
                $row ??= new UserContactPoint;
                $row->forceFill(['user_id'=>$user->id,'kind'=>$kind,'value'=>$kind==='role_email' ? IdentitySupport::email($value) : $value])->save();
            }
            IdentitySupport::audit('contact_updated',$user->id,$user->id);
        },3);
    }

    public function requestEmail(User $actor, string $password, string $email): void
    {
        $email=IdentitySupport::email($email);
        IdentitySupport::transaction(function () use ($actor,$password,$email) {
            $user=User::whereKey($actor->id)->lockForUpdate()->firstOrFail();
            IdentitySupport::active($user); IdentitySupport::password($user,$password);
            if (! $user->username) throw ValidationException::withMessages(['username'=>'Elige primero tu nombre de usuario para conservar una vía de acceso propia.']);
            // Respond identically whether the requested email is already held or not.
            if (User::whereRaw('LOWER(TRIM(email)) = ?',[$email])->where('id','<>',$user->id)->exists()) return;
            [$challenge,$token]=app(AccountRecovery::class)->challenge($user,'verify_email',$email,$user->id);
            IdentitySupport::audit('personal_email_requested',$user->id,$user->id,challenge:$challenge->id);
            \App\Jobs\SendIdentityMail::enqueue('challenge',$challenge->id,$token);
        },3);
    }

    public function verifyEmail(User $actor, string $token): User
    {
        $candidate=app(AccountRecovery::class)->inspect($token);
        abort_unless($candidate && $candidate->purpose==='verify_email' && $candidate->user_id===$actor->id,410);
        return IdentitySupport::transaction(function () use ($actor,$candidate) {
            $user=User::whereKey($actor->id)->lockForUpdate()->firstOrFail(); IdentitySupport::active($user);
            $challenge=IdentityChallenge::whereKey($candidate->id)->lockForUpdate()->firstOrFail();
            app(AccountRecovery::class)->assertUsable($challenge,$user);
            $email=$challenge->destination;
            if (! $user->username || User::whereRaw('LOWER(TRIM(email)) = ?',[$email])->where('id','<>',$user->id)->exists()) throw ValidationException::withMessages(['email'=>'No es posible confirmar el correo. Solicita una nueva verificación.']);
            $challenge->forceFill(['used_at'=>now()])->save();
            app(AccountCredentials::class)->rotate($user);
            $user->forceFill(['email'=>$email,'email_verified_at'=>now(),'auth_identity_mode'=>'personal'])->save();
            IdentitySupport::audit('personal_email_verified',$user->id,$user->id,challenge:$challenge->id);
            return $user;
        },3);
    }
}
