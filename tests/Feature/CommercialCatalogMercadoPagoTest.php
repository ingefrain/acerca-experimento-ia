<?php

namespace Tests\Feature;

use App\Billing\BillingOperations;
use App\Models\CommercialSolution;
use App\Models\Subscription;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\Support\MercadoPagoFixtures;
use Tests\TestCase;

class CommercialCatalogMercadoPagoTest extends TestCase
{
    use MercadoPagoFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 10, 1)->setTime(12, 0));
        $this->billingFixture();
    }

    public function test_local_terms_freeze_at_start_survive_offer_changes_and_retries_without_remote_fields(): void
    {
        $solution = CommercialSolution::create(['name' => 'Agenda original', 'slug' => 'appointments', 'commercial_layer' => 'conversion']);
        $row = $this->plan->solutions()->create(['commercial_solution_id' => $solution->id, 'limits' => ['staff_count' => 3]]);
        $this->operation->delete();
        $key = (string) Str::uuid();
        $service = app(BillingOperations::class);
        $operation = $service->start($this->organization, $this->version, 'buyer@example.test', 'ephemeral-test-token', $key);
        $this->assertSame(3, $operation->request_data['commercial_snapshot']['solutions'][0]['limits']['staff_count']);
        $row->update(['limits' => ['staff_count' => 50]]);
        $solution->update(['name' => 'Agenda nueva', 'is_active' => false]);
        $again = $service->start($this->organization, $this->version, 'buyer@example.test', 'new-token', $key);
        // Compare persisted JSON on both sides: PostgreSQL JSONB canonicalizes object key order.
        $this->assertSame($operation->fresh()->request_data, $again->request_data);
        foreach (['remoteSubscription', 'invoice', 'remotePayment'] as $property) {
            $this->{$property}['external_reference'] = $operation->id;
        }
        $this->assertSame('processed', $this->processBillingEvent()->status);
        $contract = Subscription::sole();
        $this->assertSame(3, $contract->solutions()->sole()->limits->staff_count);
        $this->assertSame('Agenda original', $contract->solutions()->sole()->solution_name_snapshot);
        $this->assertNotNull($contract->commercial_terms_confirmed_at);
        $this->assertNull($contract->commercial_terms_confirmed_by);
        $this->assertSame(config('acerca.timezone'), $contract->usage_timezone);
        $this->assertSame('processed', $this->processBillingEvent()->status);
        $this->assertDatabaseCount('subscription_solutions', 1);
        Http::assertSent(function ($request) {
            if ($request->method() !== 'POST' || ! str_ends_with($request->url(), '/preapproval')) {
                return false;
            }
            $this->assertEqualsCanonicalizing(['preapproval_plan_id', 'reason', 'external_reference', 'payer_email', 'card_token_id', 'status', 'back_url'], array_keys($request->data()));

            return true;
        });
    }

    public function test_old_operation_without_snapshot_stays_pending_even_if_plan_now_has_solutions(): void
    {
        $solution = CommercialSolution::create(['name' => 'Agenda', 'slug' => 'appointments', 'commercial_layer' => 'conversion']);
        $this->plan->solutions()->create(['commercial_solution_id' => $solution->id, 'limits' => []]);
        $this->assertSame('processed', $this->processBillingEvent()->status);
        $this->assertNull(Subscription::sole()->commercial_terms_confirmed_at);
        $this->assertDatabaseCount('subscription_solutions', 0);
    }
}
