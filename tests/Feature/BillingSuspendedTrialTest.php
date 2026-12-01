<?php

namespace Tests\Feature;

use App\Services\BillingService;
use App\Services\SubscriptionStatusService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\CreatesSaas;
use Tests\TestCase;

class BillingSuspendedTrialTest extends TestCase
{
    use CreatesSaas, RefreshDatabase;

    public function test_trial_conditions_cannot_be_changed_through_manual_subscription_editor(): void
    {
        $trial = $this->a->currentSubscription;
        $trial->update(['is_free_trial' => true, 'status' => 'trial', 'trial_ends_at' => now()->addDays(30)]);
        try {
            app(BillingService::class)->updateSubscription($trial, ['status' => 'suspended']);
            $this->fail('Trial conditions changed through manual editor');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('status', $e->errors());
        }
        $this->assertSame('trial', app(SubscriptionStatusService::class)->status($this->a->fresh()));
        $this->assertSame('trial', $trial->fresh()->status);
    }
}
