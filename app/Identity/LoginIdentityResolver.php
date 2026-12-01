<?php

namespace App\Identity;

use App\Models\EmployeeAccessIdentifier;
use App\Models\User;
use Illuminate\Http\Request;

final class LoginIdentityResolver
{
    public ?int $organizationId = null;

    public function resolve(Request $request): ?User
    {
        $this->organizationId=null;
        if ($request->attributes->get('unified_invalid')) return null;
        $mode=$request->input('mode','legacy');
        if (in_array($mode,['legacy','personal_email'],true)) {
            $users=User::whereRaw('LOWER(TRIM(email)) = ?', [IdentitySupport::email((string)$request->input('email'))])->limit(2)->get();
            if ($users->count() !== 1) return null;
            $user=$users->first();
            if ($user->auth_identity_mode === 'personal' && ! $user->email_verified_at) return null;
            if ($mode === 'personal_email' && ! $user->email_verified_at) return null;
            return $user;
        }
        if (! IdentitySupport::installed()) return null;
        if ($mode === 'username') return User::where('username',strtolower(trim((string)$request->input('username'))))->first();
        if ($mode !== 'employee_number' || ! \App\Attendance\EmployeeAccessFeature::enabled()) return null;
        $org=\App\Models\Organization::withoutGlobalScope('tenant')->where('employee_login_code',strtoupper(trim((string)$request->input('company_code'))))->where('is_active',true)->first();
        if (! $org || ! \App\Attendance\EmployeeAccessFeature::allows($org->id)) return null;
        $id=EmployeeAccessIdentifier::where('organization_id',$org->id)->where('employee_number',strtoupper(trim((string)$request->input('employee_number'))))->where('status','linked')->value('user_id');
        $user=$id ? User::find($id) : null;
        if (! $user) return null;
        $grant=\App\Models\EmployeeAccessGrant::where('organization_id',$org->id)->where('user_id',$user->id)->first();
        if (! $grant || ! app(\App\Policies\EmployeeAccessPolicy::class)->view($user,$grant)) return null;
        $this->organizationId=$org->id;
        return $user;
    }

    public function fingerprint(Request $request): string
    {
        $mode=$request->input('mode','legacy');
        return match ($mode) {
            'username'=>'username:'.strtolower(trim((string)$request->input('username'))),
            'employee_number'=>'employee:'.strtoupper(trim((string)$request->input('company_code'))).'|'.strtoupper(trim((string)$request->input('employee_number'))),
            default=>IdentitySupport::email((string)$request->input('email')),
        };
    }
}
