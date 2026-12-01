<?php

namespace App\Policies;

use App\Models\LoyaltyCustomer;
use App\Models\User;
use App\Tenancy\OrganizationContext;

class LoyaltyCustomerPolicy extends TenantResourcePolicy
{
    public function manageState(User $user, LoyaltyCustomer $customer): bool
    {
        return $this->update($user, $customer) && app(OrganizationContext::class)->role === 'organization_admin';
    }
}
