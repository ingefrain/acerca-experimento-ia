<?php

namespace App\Attendance;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class LaborPolicy
{
    public const CAPABILITIES = ['employee.view','employee.create','employee.edit','employer.view','employer.manage',
        'employment.create','employment.edit','employment.end','employment.rehire','history.view','account.link'];

    public static function enabled(): bool
    {
        return EmployeeAccessFeature::enabled() && \App\Identity\IdentitySupport::enabled()
            && config('attendance.labor_enabled', false) === true;
    }

    public function allows(User $user, ?Organization $org, string $capability): bool
    {
        return $org && in_array($capability,self::CAPABILITIES,true) && \App\Attendance\Security\Authorization::allows($user,$org->id,$capability);
    }

    public function enter(User $user, ?Organization $org): bool
    {
        return $this->allows($user,$org,'employee.view') || $this->allows($user,$org,'employer.view');
    }

    public function ownGrant(User $user, int $org): object
    {
        abort_unless(self::enabled() && EmployeeAccessFeature::allows($org),404);
        abort_unless($user->is_active && ! $user->activation_pending
            && Organization::withoutGlobalScope('tenant')->whereKey($org)->where('is_active',true)->exists(),403);
        $grant=DB::table('employee_access_grants')->where('organization_id',$org)->where('user_id',$user->id)
            ->whereIn('status',['active','historical'])->whereNotNull('accepted_at')->first();
        abort_unless($grant,403);
        return $grant;
    }
}
