<?php

namespace Tests\Feature;

use App\Models\Charge;
use App\Models\Payment;
use App\Models\SubscriptionStateChange;
use App\Models\User;
use App\Services\BillingService;
use App\Services\ChargeWaiverService;
use App\Services\ManualPaymentApplicationService;
use App\Services\ManualSubscriptionReactivationService;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Concerns\CreatesSaas;
use Tests\TestCase;

class SubscriptionTransitionEvidenceTest extends TestCase
{
    use CreatesSaas {setUp as private setUpSaas; }
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        $this->setUpSaas();
        $this->admin = User::factory()->superAdmin()->create();
        $this->actingAs($this->admin);
        $this->travelTo(CarbonImmutable::parse('2026-11-08 08:15:00', 'America/Mexico_City'));
        $this->a->currentSubscription->update(['status' => 'expired', 'billing_mode' => 'manual', 'starts_at' => now()->subMonths(3), 'paid_through' => now()->subMonth(), 'renews_at' => now()->subMonth(), 'grace_ends_at' => now()->subDays(20)]);
    }

    private function reactivate(): SubscriptionStateChange
    {
        app(ManualSubscriptionReactivationService::class)->reactivate($this->a, $this->admin->id, 'Excepción autorizada');

        return SubscriptionStateChange::sole();
    }

    public function test_manual_evidence_records_utc_actor_reason_contract_and_retry_without_financial_records(): void
    {
        $before = SubscriptionStateChange::snapshot($this->a->currentSubscription);
        $event = $this->reactivate();
        $m = $event->metadata;
        $this->assertSame('structured', $event->evidenceStatus());
        $this->assertSame($before, $m['before']);
        $this->assertSame('administrative_reactivation', $m['operation_type']);
        $this->assertSame('Excepción autorizada', $m['reason']);
        $this->assertSame($this->admin->id, $event->user_id);
        $this->assertSame('2026-11-08T14:15:00.000000Z', $m['coverage_start_utc']);
        $this->assertSame($m['coverage_end_utc'], $m['after']['paid_through']);
        $this->assertSame($before['plan_id'], $m['after']['plan_id']);
        $this->assertSame($this->a->currentSubscription->id, $m['source']['id']);
        try {
            $this->reactivate();
            $this->fail('Repeated activation');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('reactivation', $e->errors());
        }
        $this->assertDatabaseCount('subscription_state_changes', 1);
        $this->assertDatabaseCount('charges', 0);
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_actor_and_reason_are_required_and_rejected_operations_leave_no_evidence(): void
    {
        foreach ([[$this->client->id, 'Reason', 403], [$this->admin->id, '  ', 422]] as [$actor,$reason,$status]) {
            try {
                app(ManualSubscriptionReactivationService::class)->reactivate($this->a, $actor, $reason);
                $this->fail('Invalid activation');
            } catch (HttpException $e) {
                $this->assertSame($status, $e->getStatusCode());
            } catch (ValidationException $e) {
                $this->assertSame(422, $status);
                $this->assertArrayHasKey('reason', $e->errors());
            }
        }
        $this->assertDatabaseCount('subscription_state_changes', 0);
        $this->assertSame('expired', $this->a->currentSubscription->fresh()->status);
    }

    public function test_administrative_suspension_has_evidence_and_cannot_be_reactivated(): void
    {
        app(BillingService::class)->updateSubscription($this->a->currentSubscription, ['status' => 'suspended', 'renews_at' => null, 'notes' => 'Revisión administrativa']);
        $event = SubscriptionStateChange::sole();
        $this->assertSame('administrative_suspension', $event->metadata['operation_type']);
        $this->assertSame('Revisión administrativa', $event->metadata['reason']);
        $this->assertSame($this->admin->id, $event->user_id);
        try {
            $this->reactivate();
            $this->fail('Suspension lifted');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('reactivation', $e->errors());
        }
        $this->assertDatabaseCount('subscription_state_changes', 1);
        $this->assertSame('suspended', $this->a->currentSubscription->fresh()->status);
    }

    private function charge(): Charge
    {
        return Charge::create(['organization_id' => $this->a->id, 'subscription_id' => $this->a->currentSubscription->id, 'kind' => 'subscription', 'amount' => '100.00', 'currency' => 'MXN', 'due_date' => now()->toDateString(), 'status' => 'pending', 'concept' => 'Lab contract']);
    }

    public function test_contractual_payment_and_replay_record_one_recovery_with_source(): void
    {
        $charge = $this->charge();
        $data = ['amount' => '100.00', 'paid_at' => now()->toDateString(), 'payment_method' => 'cash', 'concept' => 'Lab payment', 'idempotency_key' => (string) Str::uuid()];
        app(ManualPaymentApplicationService::class)->registerAndApply($charge, $data, $this->admin->id);
        app(ManualPaymentApplicationService::class)->registerAndApply($charge, $data, $this->admin->id);
        $m = SubscriptionStateChange::sole()->metadata;
        $this->assertSame('contractual_payment', $m['operation_type']);
        $this->assertSame($charge->id, $m['source']['id']);
        $this->assertSame([Payment::sole()->id], $m['source']['payment_ids']);
        $this->assertSame($charge->fresh()->period_end->utc()->toISOString(), $m['coverage_end_utc']);
        $this->assertDatabaseCount('payments', 1);
    }

    public function test_waiver_has_distinct_evidence_and_never_creates_payment(): void
    {
        $charge = $this->charge();
        $data = ['amount' => '100.00', 'reason' => 'Concesión autorizada', 'grants_coverage' => true, 'idempotency_key' => (string) Str::uuid()];
        $grant = app(ChargeWaiverService::class)->waive($charge, $data, $this->admin->id);
        app(ChargeWaiverService::class)->waive($charge, $data, $this->admin->id);
        $event = SubscriptionStateChange::sole();
        $this->assertSame('waiver_coverage', $event->metadata['operation_type']);
        $this->assertSame($data['reason'], $event->metadata['reason']);
        $this->assertSame([$grant->id], $event->metadata['source']['adjustment_ids']);
        $this->assertSame($this->admin->id, $event->user_id);
        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseCount('charge_adjustments', 1);
    }

    public function test_history_is_immutable_through_model_and_raw_sql(): void
    {
        $event = $this->reactivate();
        foreach (['model_update', 'model_delete', 'sql_update', 'sql_delete'] as $op) {
            try {
                DB::transaction(function () use ($event, $op) {
                    match ($op) {
                        'model_update' => $event->update(['to_status' => 'cancelled']),'model_delete' => $event->delete(),'sql_update' => DB::table('subscription_state_changes')->where('id', $event->id)->update(['to_status' => 'cancelled']),'sql_delete' => DB::table('subscription_state_changes')->where('id', $event->id)->delete()
                    };
                });
                $this->fail('History mutated');
            } catch (\LogicException|QueryException $e) {
                $this->assertStringContainsString('subscription_history_immutable', $e->getMessage());
            }
        }
        $this->assertSame('active', $event->fresh()->to_status);
    }

    public function test_cross_organization_history_is_rejected_by_model_and_database(): void
    {
        $row = ['organization_id' => $this->b->id, 'subscription_id' => $this->a->currentSubscription->id, 'from_status' => 'expired', 'to_status' => 'active'];
        try {
            SubscriptionStateChange::create($row);
            $this->fail('Wrong tenant accepted');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('subscription_id', $e->errors());
        }
        try {
            DB::transaction(fn () => DB::table('subscription_state_changes')->insert($row));
            $this->fail('SQL wrong tenant accepted');
        } catch (QueryException $e) {
            $this->assertStringContainsString('subscription_history_tenant_mismatch', $e->getMessage());
        }
        $this->assertDatabaseCount('subscription_state_changes', 0);
    }

    public function test_failed_audit_insert_rolls_back_coverage(): void
    {
        $before = $this->a->currentSubscription->fresh()->getAttributes();
        $dispatcher = SubscriptionStateChange::getEventDispatcher();
        $isolated = clone $dispatcher;
        SubscriptionStateChange::setEventDispatcher($isolated);
        SubscriptionStateChange::creating(fn () => throw new \RuntimeException('injected audit failure'));
        try {
            $this->reactivate();
            $this->fail('Failure missing');
        } catch (\RuntimeException $e) {
            $this->assertSame('injected audit failure', $e->getMessage());
        } finally {
            SubscriptionStateChange::setEventDispatcher($dispatcher);
        }
        $this->assertSame($before, $this->a->currentSubscription->fresh()->getAttributes());
        $this->assertDatabaseCount('subscription_state_changes', 0);
        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseCount('charges', 0);
    }

    public function test_legacy_history_is_labeled_without_backfill(): void
    {
        $event = SubscriptionStateChange::create(['organization_id' => $this->a->id, 'subscription_id' => $this->a->currentSubscription->id, 'from_status' => 'expired', 'to_status' => 'active']);
        $this->assertSame('legacy_incomplete',$event->evidenceStatus());
        $this->assertNull($event->fresh()->metadata);
        $this->get('/admin/organizations/'.$this->a->id.'?section=history')->assertOk()->assertSee('Historial legado incompleto');
    }
}
