<?php

namespace App\Policies;

use App\Models\LoyaltyVisit;
use App\Models\User;
use App\Tenancy\OrganizationContext;

class LoyaltyVisitPolicy extends TenantResourcePolicy
{
    public function void(User $user, LoyaltyVisit $visit): bool
    {
        return $this->update($user, $visit)
            && app(OrganizationContext::class)->role === 'organization_admin';
    }
}
