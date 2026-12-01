<?php

namespace App\Policies;

use App\Models\SupportRequest;
use App\Models\User;
use App\Tenancy\OrganizationContext;

class SupportRequestPolicy
{
    public function viewAny(User $user): bool
    {
        if (! $user->is_active || $user->activation_pending || $user->isCommercialExecutive()) {
            return false;
        }
        $context = app(OrganizationContext::class);

        return $user->is_super_admin || ($context->user?->id === $user->id && $context->id()
            && in_array($context->role, ['organization_admin', 'organization_editor', 'organization_viewer'], true));
    }

    public function create(User $user): bool
    {
        return ! $user->is_super_admin && $this->viewAny($user);
    }

    public function view(User $user, SupportRequest $support): bool
    {
        $context = app(OrganizationContext::class);

        return $this->viewAny($user) && ($user->is_super_admin || ((int) $support->organization_id === $context->id()
            && ($context->role === 'organization_admin' || (int) $support->user_id === $user->id)));
    }

    public function update(User $user, SupportRequest $support): bool
    {
        return $user->is_super_admin && $this->viewAny($user);
    }
}
