<?php

namespace App\Services;

use App\Models\Organization;
use App\Tenancy\OrganizationContext;

class PrivacyAccess
{
    public function canManage(Organization $organization): bool
    {
        $context = app(OrganizationContext::class);

        return (bool) ($context->user?->is_active && ($context->user->is_super_admin ||
            ($context->id() === $organization->id && $context->role === 'organization_admin')));
    }

    public function authorize(Organization $organization): void
    {
        abort_unless($this->canManage($organization), 403);
    }
}
