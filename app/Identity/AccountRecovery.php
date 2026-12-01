<?php

namespace App\Identity;

use App\Models\AccountRecoveryCase;
use App\Models\AccountRecoveryCode;
use App\Models\EmployeeAccessGrant;
use App\Models\EmployeeAccessIdentifier;
use App\Models\IdentityChallenge;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

final class AccountRecovery
{
    public function challenge(User $user, string $purpose, ?string $destination, ?int $actor = null, ?int $case = null): array
    {
        IdentityChallenge::where('user_id',$user->id)->where('purpose',$purpose)->whereNull('used_at')->whereNull('revoked_at')->update(['revoked_at'=>now()]);
        $raw=bin2hex(random_bytes(32)); $row=new IdentityChallenge;
        $row->forceFill(['user_id'=>$user->id,'purpose'=>$purpose,'token_hash'=>hash('sha256',$raw),'destination'=>$destination,
            'case_id'=>$case,'credential_version'=>$user->credential_version,'created_by'=>$actor,
            'expires_at'=>now()->addMinutes($purpose==='recover_qr' ? 10 : 30)])->save();
        return [$row,$raw];
    }

    public function inspect(string $token): ?IdentityChallenge
    {
        if (! IdentitySupport::enabled() || ! preg_match('/\A[a-f0-9]{64}\z/',$token)) return null;
        $row=IdentityChallenge::where('token_hash',hash('sha256',$token))->first();
        return $row && ! $row->used_at && ! $row->revoked_at && $row->expires_at->isFuture() ? $row : null;
    }
    public function assertUsable(IdentityChallenge $row, User $user): void
    {
        IdentitySupport::active($user);
        abort_unless(! $row->used_at && ! $row->revoked_at && $row->expires_at->isFuture() && $row->credential_version===$user->credential_version,410);
    }

    public function email(string $email): void
    {
        $users=User::whereRaw('LOWER(TRIM(email)) = ?', [IdentitySupport::email($email)])->limit(2)->get();
        if ($users->count()!==1) return;
        IdentitySupport::transaction(function () use ($users) {
            $user=User::whereKey($users->first()->id)->lockForUpdate()->firstOrFail();
            if (! $user->is_active || $user->activation_pending || ! $user->email_verified_at) return;
            [$row,$token]=$this->challenge($user,'recover_email',$user->email);
            IdentitySupport::audit('recovery_email_requested',$user->id,null,challenge:$row->id);
            \App\Jobs\SendIdentityMail::enqueue('challenge',$row->id,$token);
        },3);
    }

    public function codes(User $actor, string $password): array
    {
        return IdentitySupport::transaction(function () use ($actor,$password) {
            $user=User::whereKey($actor->id)->lockForUpdate()->firstOrFail();
            IdentitySupport::active($user); IdentitySupport::password($user,$password);
            if (! $user->username) throw ValidationException::withMessages(['username'=>'Elige primero tu nombre de usuario para poder utilizar tus códigos de recuperación.']);
            AccountRecoveryCode::where('user_id',$user->id)->whereNull('used_at')->whereNull('revoked_at')->update(['revoked_at'=>now()]);
            $generation=bin2hex(random_bytes(16)); $codes=[];
            for ($i=0;$i<10;$i++) {
                $selector=bin2hex(random_bytes(12)); $secret=bin2hex(random_bytes(16));
                $row=new AccountRecoveryCode;
                $row->forceFill(['user_id'=>$user->id,'generation'=>$generation,'selector'=>$selector,'secret_hash'=>Hash::make($secret)])->save();
                $codes[]=$selector.'.'.$secret;
            }
            IdentitySupport::audit('recovery_codes_generated',$user->id,$user->id);
            return $codes;
        },3);
    }

    private function consumeCode(User $user, string $code): void
    {
        $parts=explode('.',trim($code));
        $row=count($parts)===2 ? AccountRecoveryCode::where('user_id',$user->id)->where('selector',$parts[0])->lockForUpdate()->first() : null;
        if (! $row || $row->used_at || $row->revoked_at || ! Hash::check($parts[1],$row->secret_hash)) throw ValidationException::withMessages(['recovery_code'=>'No es posible recuperar el acceso con esos datos.']);
        $row->forceFill(['used_at'=>now()])->save();
    }

    public function resetCode(string $username, string $code, string $password): void
    {
        IdentitySupport::transaction(function () use ($username,$code,$password) {
            $user=User::where('username',strtolower(trim($username)))->lockForUpdate()->first();
            if (! $user || ! $user->is_active || $user->activation_pending) throw ValidationException::withMessages(['recovery_code'=>'No es posible recuperar el acceso con esos datos.']);
            $this->consumeCode($user,$code);
            app(AccountCredentials::class)->rotate($user,$password);
            IdentitySupport::audit('password_recovered_code',$user->id,$user->id);
        },3);
    }

    public function monoCompany(User $user, int $orgId): bool
    {
        if ($user->auth_identity_mode!=='personal' || $user->is_super_admin || $user->internal_role!==null || ! $user->is_active || $user->activation_pending) return false;
        if (DB::table('organization_user')->where('user_id',$user->id)->where('is_active',true)->exists()) return false;
        if (EmployeeAccessGrant::where('user_id',$user->id)->where('organization_id','<>',$orgId)->whereIn('status',['pending_acceptance','active','historical'])->exists()) return false;
        return EmployeeAccessGrant::where('user_id',$user->id)->where('organization_id',$orgId)->whereIn('status',['active','historical'])->whereNotNull('accepted_at')->exists();
    }

    public function supervised(User $actor, int $orgId, int $identifierId): array
    {
        return IdentitySupport::transaction(function () use ($actor,$orgId,$identifierId) {
            $org=Organization::withoutGlobalScope('tenant')->whereKey($orgId)->lockForUpdate()->firstOrFail(); IdentitySupport::manager($actor,$org);
            $id=EmployeeAccessIdentifier::where('organization_id',$orgId)->whereKey($identifierId)->whereNotNull('user_id')->firstOrFail();
            $user=User::whereKey($id->user_id)->lockForUpdate()->firstOrFail(); IdentitySupport::active($user);
            $eligible=$this->monoCompany($user,$orgId);
            $case=new AccountRecoveryCase;
            $case->forceFill(['user_id'=>$user->id,'organization_id'=>$orgId,'requested_by'=>$actor->id,'kind'=>$eligible ? 'supervised' : 'independent',
                'status'=>$eligible ? 'approved' : 'needs_independent_evidence','evidence_method'=>$eligible ? 'supervised_presence' : null,'expires_at'=>now()->addMinutes($eligible ? 10 : 1440)])->save();
            IdentitySupport::audit('recovery_case_opened',$user->id,$actor->id,$orgId,$case->id);
            return $eligible ? [$case,...$this->challenge($user,'recover_qr',null,$actor->id,$case->id)] : [$case,null,null];
        },3);
    }

    public function reviewer(User $actor, ?User $subject = null): void
    {
        abort_unless(IdentitySupport::enabled() && $actor->is_active && ! $actor->activation_pending
            && in_array($actor->id,config('identity.recovery_reviewers',[]),true),403);
        if (! $subject) return;
        abort_if($actor->id===$subject->id,403);
        $orgs=EmployeeAccessGrant::where('user_id',$subject->id)->pluck('organization_id')->merge(DB::table('organization_user')->where('user_id',$subject->id)->pluck('organization_id'));
        abort_if(DB::table('employee_access_managers')->where('user_id',$actor->id)->whereIn('organization_id',$orgs)->whereNull('revoked_at')->exists()
            || DB::table('organization_user')->where('user_id',$actor->id)->whereIn('organization_id',$orgs)->where('is_active',true)->exists(),403);
    }

    // The holder provides a previously bound personal factor; a reviewer's assertion is not evidence.
    public function proveCase(int $caseId, string $code): void
    {
        $candidate=AccountRecoveryCase::findOrFail($caseId);
        IdentitySupport::transaction(function () use ($candidate,$code) {
            $user=User::whereKey($candidate->user_id)->lockForUpdate()->firstOrFail();
            $case=AccountRecoveryCase::whereKey($candidate->id)->lockForUpdate()->firstOrFail();
            IdentitySupport::active($user);
            abort_unless($case->kind==='independent' && $case->status==='needs_independent_evidence' && $case->expires_at->isFuture(),410);
            $this->consumeCode($user,$code);
            $case->forceFill(['evidence_method'=>'personal_recovery_code','status'=>'verified','revision'=>$case->revision+1])->save();
            IdentitySupport::audit('independent_evidence_verified',$user->id,$user->id,case:$case->id);
        },3);
    }

    public function review(User $actor, int $caseId, int $revision, string $password): array
    {
        $candidate=AccountRecoveryCase::findOrFail($caseId);
        return IdentitySupport::transaction(function () use ($actor,$candidate,$revision,$password) {
            $user=User::whereKey($candidate->user_id)->lockForUpdate()->firstOrFail(); IdentitySupport::active($user);
            $reviewer=User::whereKey($actor->id)->lockForUpdate()->firstOrFail(); $this->reviewer($reviewer,$user); IdentitySupport::password($reviewer,$password);
            $case=AccountRecoveryCase::whereKey($candidate->id)->lockForUpdate()->firstOrFail();
            abort_unless($case->kind==='independent' && $case->status==='verified' && $case->revision===$revision && $case->expires_at->isFuture(),409);
            abort_if($case->reviewer_one===$actor->id,403);
            if (! $case->reviewer_one) {
                $case->forceFill(['reviewer_one'=>$actor->id,'revision'=>$case->revision+1])->save();
                IdentitySupport::audit('independent_first_review',$user->id,$actor->id,case:$case->id);
                return [$case,null,null];
            }
            $first=User::whereKey($case->reviewer_one)->lockForUpdate()->firstOrFail(); $this->reviewer($first,$user);
            $case->forceFill(['reviewer_two'=>$actor->id,'status'=>'approved','revision'=>$case->revision+1,'expires_at'=>now()->addMinutes(10)])->save();
            IdentitySupport::audit('independent_approved',$user->id,$actor->id,case:$case->id);
            return [$case,...$this->challenge($user,'recover_qr',null,$actor->id,$case->id)];
        },3);
    }

    public function reset(string $token, string $password): void
    {
        $candidate=$this->inspect($token); abort_unless($candidate && $candidate->purpose!=='verify_email',410);
        IdentitySupport::transaction(function () use ($candidate,$password) {
            $case=$candidate->case_id ? AccountRecoveryCase::findOrFail($candidate->case_id) : null;
            if ($case?->kind==='supervised') Organization::withoutGlobalScope('tenant')->whereKey($case->organization_id)->lockForUpdate()->firstOrFail();
            $user=User::whereKey($candidate->user_id)->lockForUpdate()->firstOrFail();
            $challenge=IdentityChallenge::whereKey($candidate->id)->lockForUpdate()->firstOrFail(); $this->assertUsable($challenge,$user);
            if ($challenge->purpose==='recover_email') abort_unless($user->email_verified_at && $user->email===$challenge->destination,410);
            if ($case) {
                $case=AccountRecoveryCase::whereKey($case->id)->lockForUpdate()->firstOrFail();
                abort_unless($case->status==='approved' && $case->expires_at->isFuture(),410);
                if ($case->kind==='supervised') {
                    $issuer=User::findOrFail($case->requested_by); $org=Organization::withoutGlobalScope('tenant')->findOrFail($case->organization_id);
                    IdentitySupport::manager($issuer,$org); abort_unless($this->monoCompany($user,$org->id),403);
                } else {
                    abort_unless($case->evidence_method && $case->reviewer_one && $case->reviewer_two && $case->reviewer_one!==$case->reviewer_two,403);
                    $reviewers=User::whereIn('id',[$case->reviewer_one,$case->reviewer_two])->orderBy('id')->lockForUpdate()->get();
                    abort_unless($reviewers->count()===2,403);
                    foreach ($reviewers as $reviewer) $this->reviewer($reviewer,$user);
                }
                $case->forceFill(['status'=>'consumed','revision'=>$case->revision+1])->save();
            }
            $challenge->forceFill(['used_at'=>now()])->save();
            app(AccountCredentials::class)->rotate($user,$password);
            IdentitySupport::audit('password_recovered',$user->id,$user->id,case:$case?->id,challenge:$challenge->id);
        },3);
    }

    public function revokeCase(User $actor, int $caseId, int $revision, ?int $orgId, string $password = ''): void
    {
        $candidate=AccountRecoveryCase::findOrFail($caseId);
        IdentitySupport::transaction(function () use ($actor,$candidate,$revision,$orgId,$password) {
            if ($orgId) {
                abort_unless($candidate->organization_id===$orgId && $candidate->kind==='supervised',404);
                $org=Organization::withoutGlobalScope('tenant')->whereKey($orgId)->lockForUpdate()->firstOrFail();
                IdentitySupport::manager($actor,$org);
            }
            $user=User::whereKey($candidate->user_id)->lockForUpdate()->firstOrFail();
            if (! $orgId) { $this->reviewer($actor->fresh(),$user); IdentitySupport::password($actor->fresh(),$password); }
            $case=AccountRecoveryCase::whereKey($candidate->id)->lockForUpdate()->firstOrFail();
            abort_unless($case->revision===$revision && ! in_array($case->status,['consumed','revoked'],true),409);
            $case->forceFill(['status'=>'revoked','revision'=>$case->revision+1])->save();
            IdentityChallenge::where('case_id',$case->id)->whereNull('used_at')->update(['revoked_at'=>now()]);
            IdentitySupport::audit('recovery_case_revoked',$user->id,$actor->id,$orgId,$case->id);
        },3);
    }
}
