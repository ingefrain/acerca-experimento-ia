<?php

namespace App\Billing;

use App\Models\Charge;
use App\Models\Organization;

class ClientCheckoutEligibility
{
    public function __construct(private ProviderScope $scope) {}

    public function allows(Charge $charge, Organization $organization): bool
    {
        try {
            $this->ensure($charge, $organization);
        } catch (BillingFailure) {
            return false;
        }

        return true;
    }

    public function ensureTrialHasEnded(Charge $charge): void
    {
        $subscription = $charge->subscription;
        if (! $subscription?->trial_subscription_id || $subscription->paid_through) return;
        $trial = \App\Models\Subscription::find($subscription->trial_subscription_id);
        if (! $trial || ! $trial->is_free_trial || ! $trial->trial_ends_at
            || $subscription->organization_id !== $charge->organization_id
            || $trial->organization_id !== $charge->organization_id || $trial->trial_ends_at->isFuture()) {
            throw new BillingFailure('trial_not_ready_for_checkout');
        }
    }

    public function ensure(Charge $charge, Organization $organization): void
    {
        if (\App\Models\Organization::whereKey($organization->id)->where('is_permanent_demo', true)->exists()) {
            throw new BillingFailure('client_checkout_not_available');
        }
        $this->ensureTrialHasEnded($charge);
        if ($charge->organization_id !== $organization->id
            || $charge->status === 'cancelled'
            || $charge->currency !== 'MXN'
            || $charge->balanceCents() <= 0) {
            throw new BillingFailure('client_checkout_not_available');
        }

        $this->scope->checkout();
        $this->scope->checkoutOrganization($organization->id);

        if ($this->scope->query($charge->billingOperations())->where('status', 'uncertain')->exists()) {
            throw new BillingFailure('client_checkout_not_available');
        }
    }
}
