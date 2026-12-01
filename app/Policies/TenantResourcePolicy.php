<?php

namespace App\Policies;

use App\Models\Organization;
use App\Models\User;
use App\Services\SubscriptionStatusService;
use App\Tenancy\OrganizationContext;
use Illuminate\Database\Eloquent\Model;

class TenantResourcePolicy
{
    public function before(User $user): ?bool
    {
        if ($user->isCommercialExecutive()) {
            return false;
        }
        return ! $user->is_active ? false : ($user->is_super_admin ? true : null);
    }

    public function viewAny(User $user): bool
    {
        $context = app(OrganizationContext::class);

        return $context->user?->id === $user->id && $context->id() !== null;
    }

    public function view(User $user, Model $model): bool
    {
        return $this->viewAny($user) && (int) ($model instanceof Organization ? $model->id : $model->organization_id) === app(OrganizationContext::class)->id();
    }

    public function create(User $user): bool
    {
        $context = app(OrganizationContext::class);

        return $this->viewAny($user) && in_array($context->role, ['organization_admin', 'organization_editor'], true)
            && $context->organization->is_active && app(SubscriptionStatusService::class)->canWrite($context->organization);
    }

    public function update(User $user, Model $model): bool
    {
        return $this->view($user, $model) && $this->create($user);
    }

    public function delete(User $user, Model $model): bool
    {
        return $this->update($user, $model);
    }
}
