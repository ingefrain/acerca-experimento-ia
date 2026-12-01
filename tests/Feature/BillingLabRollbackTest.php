<?php

namespace Tests\Feature;

use App\Models\Charge;
use App\Models\Payment;
use App\Models\User;
use App\Services\ContractualCoverageService;
use App\Services\ManualPaymentApplicationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Concerns\CreatesSaas;
use Tests\TestCase;

class BillingLabRollbackTest extends TestCase
{
    use CreatesSaas, RefreshDatabase;

    public function test_failure_after_coverage_update_rolls_back_money_period_and_audit_then_retry_is_idempotent(): void
    {
        $sub = $this->a->currentSubscription;
        $sub->update(['status' => 'expired', 'paid_through' => now()->subMonth(),
            'renews_at' => now()->subMonth(), 'grace_ends_at' => now()->subDays(20)]);
        $before = $sub->fresh()->attributesToArray();
        $actor = User::factory()->superAdmin()->create();
        $charge = Charge::create(['organization_id' => $this->a->id, 'subscription_id' => $sub->id,
            'kind' => 'subscription', 'amount' => 100, 'currency' => 'MXN', 'status' => 'pending',
            'due_date' => now()->toDateString(), 'concept' => 'LAB late rollback']);
        $inject = true;
        \App\Models\Subscription::updated(function ($updated) use ($sub, &$inject) {
            if ($inject && $updated->id === $sub->id && $updated->wasChanged('paid_through')) {
                throw new \RuntimeException('LAB after coverage update');
            }
        });
        $data = ['amount' => '100.00', 'paid_at' => now()->toIso8601String(), 'payment_method' => 'cash',
            'concept' => 'LAB late rollback', 'idempotency_key' => (string) Str::uuid()];
        try {
            app(ManualPaymentApplicationService::class)->registerAndApply($charge, $data, $actor->id);
            $this->fail('Expected injected late failure.');
        } catch (\RuntimeException $error) {
            $this->assertSame('LAB after coverage update', $error->getMessage());
        } finally {
            $inject = false;
        }
        $this->assertSame($before, $sub->fresh()->attributesToArray());
        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseCount('subscription_state_changes', 0);
        $this->assertNull($charge->fresh()->period_start);
        $this->assertSame(10000, $charge->fresh()->balanceCents());
        for ($i = 0; $i < 2; $i++) {
            app(ManualPaymentApplicationService::class)->registerAndApply($charge, $data, $actor->id);
        }
        $this->assertDatabaseCount('payments', 1);
        $this->assertDatabaseCount('subscription_state_changes', 1);
        $this->assertSame('active', $sub->fresh()->status);
    }

    public function test_failure_after_payment_insertion_rolls_back_all_financial_changes(): void
    {
        $sub = $this->a->currentSubscription;
        $before = $sub->attributesToArray();
        $actor = User::factory()->superAdmin()->create();
        $charge = Charge::create(['organization_id' => $this->a->id, 'subscription_id' => $sub->id, 'kind' => 'subscription', 'amount' => 100, 'currency' => 'MXN', 'status' => 'pending', 'due_date' => now()->toDateString(), 'concept' => 'LAB rollback']);
        $this->mock(ContractualCoverageService::class)->shouldReceive('apply')->once()->andThrow(new \RuntimeException('LAB injected coverage failure'));
        try {
            app(ManualPaymentApplicationService::class)->registerAndApply($charge, ['amount' => '100.00', 'paid_at' => now()->toIso8601String(), 'payment_method' => 'cash', 'concept' => 'LAB rollback', 'idempotency_key' => (string) Str::uuid()], $actor->id);
            $this->fail('Injected failure not raised');
        } catch (\RuntimeException $e) {
            $this->assertSame('LAB injected coverage failure', $e->getMessage());
        }
        $this->assertSame(0, Payment::where('charge_id', $charge->id)->count());
        $this->assertSame('pending', $charge->fresh()->status);
        $this->assertSame(10000, $charge->fresh()->balanceCents());
        $this->assertSame($before, $sub->fresh()->attributesToArray());
    }
}
