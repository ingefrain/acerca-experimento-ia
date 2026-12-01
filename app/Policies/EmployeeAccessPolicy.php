<?php

namespace App\Policies;

use App\Attendance\EmployeeAccessFeature;
use App\Models\EmployeeAccessGrant;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\DB;

// Deliberately independent of TenantResourcePolicy and its internal-role bypass.
class EmployeeAccessPolicy
{
    public function manage(User $user, ?Organization $organization): bool
    {
        return $organization && \App\Attendance\Security\Authorization::allows($user,$organization->id,'access.manage');
    }

    public function view(User $user, EmployeeAccessGrant $grant): bool
    {
        return $user->is_active && ! $user->activation_pending
            && (int) $grant->user_id === (int) $user->id
            && EmployeeAccessFeature::allows($grant->organization_id) && $grant->organization->is_active
            && in_array($grant->status, ['active', 'historical'], true) && $grant->accepted_at !== null;
    }
}
