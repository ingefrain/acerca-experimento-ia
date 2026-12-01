<?php

namespace App\Services;

use App\Models\LoyaltyCustomer;
use App\Models\Organization;
use App\Models\User;
use App\Tenancy\OrganizationContext;
use Illuminate\Support\Facades\Gate;

class LoyaltyBindingAuthorization
{
    public function check(Organization $organization, User $actor, ?LoyaltyCustomer $recovery = null): void
    {
        $actor = User::findOrFail($actor->id);
        abort_unless($actor->is_active && ! $actor->activation_pending && ! $actor->isCommercialExecutive(), 403);
        $context = app(OrganizationContext::class);
        abort_if($context->restricted() && ($context->id() !== $organization->id || $context->user?->id !== $actor->id), 403);
        $previous = get_object_vars($context);
        try {
            $membership = $actor->organizations()->whereKey($organization->id)->wherePivot('is_active', true)->first();
            $context->enabled = true;
            $context->commercialAccess = false;
            $context->organization = $organization;
            $context->user = $actor;
            $context->role = $membership?->pivot->role;
            Gate::forUser($actor)->authorize('create', LoyaltyCustomer::class);
            if ($recovery) {
                Gate::forUser($actor)->authorize('manageState', $recovery);
            }
            abort_unless(app(ContractedModules::class)->allows($actor, 'loyalty'), 403);
        } finally {
            foreach ($previous as $key => $value) {
                $context->$key = $value;
            }
        }
    }
}
