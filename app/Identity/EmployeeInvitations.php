<?php

namespace App\Identity;

use App\Attendance\EmployeeAccess;
use App\Models\EmployeeAccessGrant;
use App\Models\EmployeeAccessIdentifier;
use App\Models\EmployeeAccessInvitation;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class EmployeeInvitations
{
    public function issue(User $actor, int $orgId, int $identifierId, string $channel, ?string $email): array
    {
        abort_unless(in_array($channel,['email','qr'],true),422);
        if ($channel==='email' && (! $email || ! filter_var($email,FILTER_VALIDATE_EMAIL))) throw ValidationException::withMessages(['recipient'=>'Revisa la dirección de correo.']);
        return IdentitySupport::transaction(function () use ($actor,$orgId,$identifierId,$channel,$email) {
            $org=Organization::withoutGlobalScope('tenant')->whereKey($orgId)->lockForUpdate()->firstOrFail();
            IdentitySupport::manager($actor,$org);
            $identifier=EmployeeAccessIdentifier::where('organization_id',$orgId)->whereKey($identifierId)->lockForUpdate()->firstOrFail();
            // Linked numbers stay bound to the same identity, including a later rehire.
            $previous=EmployeeAccessInvitation::where('identifier_id',$identifierId)->where('status','pending')->lockForUpdate()->get();
            foreach ($previous as $old) {
                $old->forceFill(['status'=>'revoked','revoked_at'=>now()])->save();
                IdentitySupport::audit('invitation_replaced',$identifier->user_id,$actor->id,$orgId,invitation:$old->id);
            }
            $revision=1+(int)EmployeeAccessInvitation::where('identifier_id',$identifierId)->max('revision');
            $raw=bin2hex(random_bytes(32));
            $invitation=new EmployeeAccessInvitation;
            $invitation->forceFill(['organization_id'=>$orgId,'identifier_id'=>$identifierId,'issuer_user_id'=>$actor->id,
                'channel'=>$channel,'revision'=>$revision,'token_hash'=>hash('sha256',$raw),'identity_checked_at'=>now(),
                'recipient'=>$channel==='email' ? IdentitySupport::email($email) : null,'status'=>'pending',
                'delivery_status'=>$channel==='email' ? 'queued' : 'not_sent',
                'expires_at'=>now()->addMinutes(config('identity.invitation_'.$channel.'_minutes'))])->save();
            IdentitySupport::audit('invitation_issued',$identifier->user_id,$actor->id,$orgId,invitation:$invitation->id);
            if ($channel==='email') \App\Jobs\SendIdentityMail::enqueue('invitation',$invitation->id,$raw);
            return [$invitation,$raw];
        },3);
    }

    public function revoke(User $actor, int $orgId, int $id, int $revision): void
    {
        IdentitySupport::transaction(function () use ($actor,$orgId,$id,$revision) {
            $org=Organization::withoutGlobalScope('tenant')->whereKey($orgId)->lockForUpdate()->firstOrFail();
            IdentitySupport::manager($actor,$org);
            $inv=EmployeeAccessInvitation::where('organization_id',$orgId)->whereKey($id)->lockForUpdate()->firstOrFail();
            abort_unless($inv->revision===$revision && $inv->status==='pending',409);
            $inv->forceFill(['status'=>'revoked','revoked_at'=>now()])->save();
            IdentitySupport::audit('invitation_revoked',$inv->consumed_by,$actor->id,$orgId,invitation:$inv->id);
        },3);
    }

    public function inspect(string $token): ?EmployeeAccessInvitation
    {
        if (! IdentitySupport::enabled() || ! preg_match('/\A[a-f0-9]{64}\z/',$token)) return null;
        $inv=EmployeeAccessInvitation::where('token_hash',hash('sha256',$token))->first();
        if (! $inv || $inv->status!=='pending' || ! $inv->expires_at->isFuture()) return null;
        $org=Organization::withoutGlobalScope('tenant')->find($inv->organization_id);
        $issuer=User::find($inv->issuer_user_id);
        return $issuer && app(EmployeeAccess::class)->canManage($issuer,$org) ? $inv : null;
    }

    public function consume(string $token, ?User $existing, array $data): User
    {
        $candidate=$this->inspect($token);
        abort_unless($candidate,410,'La invitación ya no está disponible.');
        try {
            return IdentitySupport::transaction(function () use ($candidate,$existing,$data) {
                $org=Organization::withoutGlobalScope('tenant')->whereKey($candidate->organization_id)->lockForUpdate()->firstOrFail();
                $issuer=User::findOrFail($candidate->issuer_user_id);
                IdentitySupport::manager($issuer,$org);
                $user=$existing ? User::whereKey($existing->id)->lockForUpdate()->firstOrFail() : null;
                if ($user) { IdentitySupport::active($user); IdentitySupport::password($user,$data['current_password'] ?? ''); }
                $identifier=EmployeeAccessIdentifier::where('organization_id',$org->id)->whereKey($candidate->identifier_id)->lockForUpdate()->firstOrFail();
                $inv=EmployeeAccessInvitation::whereKey($candidate->id)->lockForUpdate()->firstOrFail();
                abort_unless($inv->status==='pending' && $inv->expires_at->isFuture(),410);
                if ($identifier->user_id && (! $user || $user->id !== $identifier->user_id)) {
                    throw ValidationException::withMessages(['identity'=>'No es posible completar esta incorporación. Inicia sesión con tu cuenta o solicita una revisión.']);
                }
                if (! $user) {
                    $username=IdentitySupport::username($data['username'] ?? '');
                    // An email collision never links or resets the existing account.
                    if (User::where('username',$username)->exists() || ($inv->recipient && User::whereRaw('LOWER(TRIM(email)) = ?',[$inv->recipient])->exists())) {
                        throw ValidationException::withMessages(['identity'=>'No es posible completar esta incorporación. Inicia sesión con tu cuenta o solicita una revisión.']);
                    }
                    $user=new User(['name'=>$data['name'],'password'=>$data['password']]);
                    $personalEmail=$inv->channel==='email' && filter_var($data['personal_email'] ?? false,FILTER_VALIDATE_BOOLEAN);
                    $user->forceFill(['username'=>$username,'auth_identity_mode'=>'personal','credential_version'=>1,
                        'email'=>$personalEmail ? $inv->recipient : null,
                        'email_verified_at'=>$personalEmail ? now() : null,'activation_pending'=>false,'is_active'=>true])->save();
                }
                $other=EmployeeAccessIdentifier::where('organization_id',$org->id)->where('user_id',$user->id)->where('id','<>',$identifier->id)->exists();
                if ($other) throw ValidationException::withMessages(['identity'=>'La cuenta ya tiene una referencia en esta organización. Solicita revisar su registro existente.']);
                $identifier->forceFill(['user_id'=>$user->id,'status'=>'linked','revision'=>$identifier->revision+1])->save();
                $inv->forceFill(['status'=>'consumed','used_at'=>now(),'consumed_by'=>$user->id])->save();
                $access=app(EmployeeAccess::class);
                $grant=EmployeeAccessGrant::where('organization_id',$org->id)->where('user_id',$user->id)->first();
                if (! $grant) $grant=$access->propose($issuer,$org->id,$user->id);
                elseif (in_array($grant->status,['historical','withdrawn','security_revoked'],true)) $grant=$access->change($issuer,$org->id,$grant->id,$grant->revision,'pending_acceptance');
                if ($grant->status==='pending_acceptance') $access->accept($user,$org->id,$grant->id,$grant->revision,$existing ? $data['current_password'] : $data['password']);
                IdentitySupport::audit('invitation_accepted',$user->id,$user->id,$org->id,invitation:$inv->id);
                return $user->fresh();
            },3);
        } catch (QueryException $e) {
            if (in_array($e->errorInfo[0] ?? '',['23505','23000'],true)) throw ValidationException::withMessages(['identity'=>'No es posible completar esta incorporación. Revisa tus datos o inicia sesión con tu cuenta existente.']);
            throw $e;
        }
    }
}
