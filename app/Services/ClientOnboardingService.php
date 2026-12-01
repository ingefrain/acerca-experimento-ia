<?php

namespace App\Services;

use App\Models\Organization;
use Illuminate\Support\Facades\DB;

class ClientOnboardingService
{
    public function __construct(private BillingService $billing, private AccountActivationService $activation) {}

    public function create(array $data, int $issuer): array
    {
        return DB::transaction(function () use ($data, $issuer) {
            $organization = Organization::create($data['organization']);
            $actor = \App\Models\User::findOrFail($issuer);
            $organization->forceFill(['created_by' => $issuer] + app(CommercialAcquisition::class)->resolve($actor, $data))->save();
            if ($data['branch']['enabled']) {
                $organization->branches()->create(collect($data['branch'])->except('enabled')->all());
            }
            $administrative = ($data['onboarding_mode'] ?? (isset($data['subscription']) ? 'administrative' : 'trial')) === 'administrative';
            abort_if($administrative && ! $actor->is_super_admin, 403);
            $subscription = $administrative
                ? $this->billing->subscribe($organization, $data['subscription'])
                : app(FreeTrial::class)->start($organization, (int) $data['trial_offer_plan_id']);
            if ($administrative && $data['charge']['enabled']) {
                $charge = collect($data['charge'])->except('enabled')->all();
                $charge += auth()->user()?->isCommercialExecutive() ? ['kind' => 'manual'] : ['subscription_id' => $subscription->id];
                $this->billing->charge($organization, $charge);
            }
            [, $link] = $this->activation->createMember($organization, $data['user'], 'organization_admin', $issuer);

            return [$organization, $link];
        }, 3);
    }
}
