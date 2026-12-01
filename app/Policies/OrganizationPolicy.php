<?php

namespace App\Policies;

use App\Models\Organization;
use App\Models\User;
use App\Tenancy\OrganizationContext;
use Illuminate\Database\Eloquent\Model;

class OrganizationPolicy extends TenantResourcePolicy
{
    public function before(User $user): ?bool
    {
        return $user->isCommercialExecutive() ? null : parent::before($user);
    }

    public function viewAny(User $user): bool
    {
        return $user->isCommercialExecutive()
            ? \App\Services\CommercialAccess::allows($user, request()->route()?->getName() ?? '')
            : parent::viewAny($user);
    }

    public function view(User $user, Model $model): bool
    {
        return $user->isCommercialExecutive() ? $this->viewAny($user) : parent::view($user, $model);
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, Model $model): bool
    {
        return $this->view($user, $model) && app(OrganizationContext::class)->role === 'organization_admin' && parent::create($user);
    }

    public function manageUsers(User $user, Organization $organization): bool
    {
        if ($user->isCommercialExecutive()) {
            return $this->view($user, $organization);
        }
        return $this->update($user, $organization);
    }
}
