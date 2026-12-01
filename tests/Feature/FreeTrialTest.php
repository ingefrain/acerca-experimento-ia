<?php

namespace Tests\Feature;

use App\Billing\CheckoutOrderReconciliationService;
use App\Models\BillingOperation;
use App\Models\CommercialSolution;
use App\Models\LoyaltyCustomer;
use App\Models\LoyaltyProgram;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Services\AgendaStaffCapacity;
use App\Services\BillingService;
use App\Services\ClientOperationsQuery;
use App\Services\CommercialCapabilities;
use App\Services\CommercialCatalogInitializer;
use App\Services\CommercialTerms;
use App\Services\FreeTrial;
use App\Services\LoyaltyCommercial;
use App\Services\LoyaltyOperations;
use App\Services\ManualPaymentApplicationService;
use App\Services\SubscriptionStatusService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\CreatesSaas;
use Tests\Fixtures\VisualPageExporter;
use Tests\TestCase;

class FreeTrialTest extends TestCase
{
    use CreatesSaas { setUp as private saasSetUp; }
    use RefreshDatabase;

    private FreeTrial $trials;

    private Plan $basic;

    protected function setUp(): void
    {
        $this->saasSetUp();
        $this->a->subscriptions()->delete();
        foreach (CommercialCapabilities::CATALOG as $slug => $fields) {
            CommercialSolution::firstOrCreate(['slug' => $slug], $fields);
        }
        app(CommercialCatalogInitializer::class)->initializeOffers();
        $this->basic = Plan::create(['name' => 'Básico', 'slug' => 'basico', 'price' => 399, 'currency' => 'MXN', 'billing_interval' => 'monthly', 'is_active' => true]);
        $input = [];
        // Explicit fixture: trial conversion must not depend on a catalogue update being deployed.
        foreach (['appointments' => ['staff_count' => 1], 'loyalty' => ['active_customers' => 500],
            'smart-links' => [], 'microsite' => [], 'leads' => []] as $slug => $limits) {
            $row = CommercialSolution::where('slug', $slug)->first();
            $metrics = [];
            foreach ($limits as $key => $value) {
                $metrics[$key] = ['mode' => 'value', 'value' => (string) $value];
            }
            $input[$row->id] = ['included' => true, 'metrics' => $metrics];
        }
        app(CommercialTerms::class)->savePlan($this->basic, ['solutions' => $input]);
        $this->trials = app(FreeTrial::class);
    }

    private function pay(Subscription $selected, ?string $key = null): array
    {
        $charge = \Tests\Fixtures\HistoricalTrialChargeFixture::create($selected);
        $data = ['amount' => $selected->amount, 'paid_at' => now()->toIso8601String(), 'payment_method' => 'mercadopago',
            'concept' => 'Pago ficticio confirmado', 'idempotency_key' => $key ?? (string) Str::uuid(),
            'provider' => 'mercadopago', 'provider_environment' => 'sandbox', 'provider_account_id' => 'fixture',
            'provider_payment_id' => $key ?? 'fixture-1', 'provider_status' => 'approved', 'provider_updated_at' => now()->toIso8601String()];
        $result = app(ManualPaymentApplicationService::class)->registerProviderAndApply($charge, $data);

        return [$charge->fresh(), $result, $data];
    }

    public function test_historical_full_access_trial_keeps_snapshot_and_server_dates(): void
    {
        $plan = $this->trials->initializeOffer();
        $this->trials->initializeOffer();
        $this->assertSame(1, Plan::where('slug', FreeTrial::PLAN)->count());
        $trial = \Tests\Fixtures\HistoricalTrialFixture::start($this->a);
        $this->assertSame('trial', $trial->status);
        $this->assertSame('0.00', $trial->amount);
        $this->assertTrue($trial->starts_at->eq(now()));
        $this->assertTrue($trial->trial_ends_at->eq(now()->addDays(30)));
        $this->assertNull($trial->grace_ends_at);
        $this->assertDatabaseCount('charges', 0);
        $this->assertSame(8, $trial->solutions()->count());
        $this->assertSame(10, app(AgendaStaffCapacity::class)->summary($this->a)['capacity']);
        $this->assertSame('unlimited', app(LoyaltyCommercial::class)->profile($this->a)['tier']);
        $this->actingAs($this->client);
        foreach (['appointments', 'loyalty', 'menus', 'microsites', 'leads', 'smart-links'] as $module) {
            if ($module === 'menus') {
                $this->get(route('admin.menus.index'))->assertRedirect(route('admin.menus.show', $this->ra['menus']));
                $this->get(route('admin.menus.show', $this->ra['menus']))->assertOk();
                continue;
            }
            $this->get(route('admin.'.$module.'.index'))->assertOk();
        }
        $response = $this->get(route('admin.subscription'))->assertOk()->assertSee('Plan que deseas contratar después');
        if ($directory = getenv('FREE_TRIAL_PREVIEW_DIRECTORY')) {
            file_put_contents($directory.'/trial.html', VisualPageExporter::render($response->getContent(), []));
        }
    }

    public function test_expiry_does_not_use_renewal_or_grace_and_keeps_readonly_plan(): void
    {
        $trial = \Tests\Fixtures\HistoricalTrialFixture::start($this->a);
        $end = $trial->trial_ends_at;
        $trial->update(['renews_at' => $end->addYear(), 'grace_ends_at' => $end->addDays(10), 'paid_through' => $end->addYear()]);
        $this->travelTo($end);
        $status = app(SubscriptionStatusService::class);
        $org = $this->a->fresh();
        $this->assertSame('expired', $status->status($org));
        $this->assertFalse($status->canWrite($org));
        $this->assertFalse($status->canUsePublicServices($org));
        $this->actingAs($this->client);
        $this->get(route('admin.subscription'))->assertOk()->assertSee('Tu prueba terminó');
        $this->post(route('admin.staff.store'), ['name' => 'Otro', 'organization_id' => $this->a->id, 'is_active' => 1])->assertForbidden();
        $this->assertDatabaseCount('charges', 0);
    }

    public function test_legacy_advance_payment_preserves_trial_until_exact_boundary(): void
    {
        $trial = \Tests\Fixtures\HistoricalTrialFixture::start($this->a);
        $end = $trial->trial_ends_at;
        $this->travel(15)->days();
        $this->actingAs($this->client)->post(route('admin.trial.select'), ['plan_id' => $this->basic->id])->assertSessionHasNoErrors();
        $selected = $this->a->subscriptions()->whereNotNull('trial_subscription_id')->sole();
        $this->assertFalse($selected->is_current);
        $this->assertNull($selected->paid_through);
        $this->assertSame($trial->id, $this->a->fresh()->currentSubscription->id);
        [$charge, $result, $data] = $this->pay($selected);
        $this->assertSame('paid', $charge->status);
        $this->assertTrue($charge->period_start->eq($end));
        $this->assertTrue($charge->period_end->eq($end->addMonthNoOverflow()));
        $this->assertSame($trial->id, $this->a->fresh()->currentSubscription->id);
        $this->assertSame(10, app(AgendaStaffCapacity::class)->summary($this->a)['capacity']);
        $this->get(route('admin.subscription'))->assertOk()->assertSee('Pago confirmado');
        app(ManualPaymentApplicationService::class)->registerProviderAndApply($charge, $data);
        $this->assertDatabaseCount('payments', 1);
        $this->assertDatabaseCount('charges', 1);
        $this->travelTo($end);
        $this->assertSame($selected->id, $this->a->fresh()->currentSubscription->id);
        $this->assertSame('active', app(SubscriptionStatusService::class)->status($this->a->fresh()));
        $this->assertSame(1, app(AgendaStaffCapacity::class)->summary($this->a)['capacity']);
        $this->assertSame(500, app(LoyaltyCommercial::class)->profile($this->a)['capacity']);
        $this->assertSame(8, $trial->solutions()->count());
        $this->assertDatabaseCount('charges', 1);
    }

    public function test_late_payment_begins_at_payment_without_retroactive_period(): void
    {
        $trial = \Tests\Fixtures\HistoricalTrialFixture::start($this->a);
        $selected = $this->trials->select($this->a, $this->basic->id);
        $this->travelTo($trial->trial_ends_at->addDays(8));
        $this->assertSame('expired', app(SubscriptionStatusService::class)->status($this->a->fresh()));
        [$charge] = $this->pay($selected);
        $this->assertTrue($charge->period_start->eq(now()));
        $this->assertTrue($selected->fresh()->starts_at->eq(now()));
        $this->assertSame('active', app(SubscriptionStatusService::class)->status($this->a->fresh()));
        $this->assertDatabaseCount('charges', 1);
    }

    public function test_over_capacity_selection_is_rejected_and_all_existing_data_is_preserved(): void
    {
        $trial = \Tests\Fixtures\HistoricalTrialFixture::start($this->a);
        $this->a->staffMembers()->create(['name' => 'Segundo', 'is_active' => true]);
        $rows = [];
        for ($i = 0; $i < 501; $i++) {
            $rows[] = ['organization_id' => $this->a->id, 'name' => 'Ficticio', 'phone_normalized' => '000000'.str_pad((string) $i, 4, '0', STR_PAD_LEFT), 'is_active' => true];
        }
        DB::table('loyalty_customers')->insert($rows);
        $customer = LoyaltyCustomer::where('organization_id', $this->a->id)->first();
        $program = LoyaltyProgram::create(['organization_id' => $this->a->id, 'name' => 'Ficticio', 'primary_color' => '#7C3AED', 'visits_required' => 1]);
        $program->milestones()->create(['organization_id' => $this->a->id, 'position' => 1, 'description' => 'Recompensa histórica']);
        app(LoyaltyOperations::class)->visit($this->a->id, $customer->id, $this->client->id, (string) Str::uuid());
        $this->assertDatabaseCount('loyalty_visits', 1);
        $this->assertDatabaseCount('loyalty_rewards', 1);
        $before = [];
        foreach (['staff_members', 'appointments', 'loyalty_customers', 'loyalty_cards', 'loyalty_visits', 'loyalty_rewards'] as $table) {
            $before[$table] = DB::table($table)->orderBy('id')->get()->toJson();
        }
        try {
            $this->trials->select($this->a, $this->basic->id);
            $this->fail('Incompatible capacity must prevent selection');
        } catch (ValidationException $error) {
            $this->assertCount(2, $error->errors()['plan_id']);
        }
        foreach ($before as $table => $json) {
            $this->assertSame($json, DB::table($table)->orderBy('id')->get()->toJson());
        }
        $this->assertDatabaseCount('charges', 0);
        $this->assertDatabaseCount('payments', 0);
        $this->assertSame($trial->id, $this->a->fresh()->currentSubscription->id);
    }

    public function test_repeated_selection_returns_same_intention_and_stale_change_is_rejected(): void
    {
        \Tests\Fixtures\HistoricalTrialFixture::start($this->a);
        $one = $this->trials->select($this->a, $this->basic->id);
        $two = $this->trials->select($this->a, $this->basic->id);
        $this->assertSame($one->id, $two->id);
        $this->assertDatabaseCount('charges', 0);
        $this->expectException(ValidationException::class);
        $this->trials->select($this->a, Plan::where('slug', 'agenda')->value('id'));
    }

    public function test_unpaid_selection_can_be_replaced_with_history_and_stale_requests_are_rejected(): void
    {
        $this->actingAs($this->client);
        $trial = \Tests\Fixtures\HistoricalTrialFixture::start($this->a);
        $original = $trial->getAttributes();
        $old = $this->trials->select($this->a, Plan::where('slug', 'agenda')->value('id'));
        $this->get(route('admin.subscription'))->assertOk()->assertSee('Puedes cambiar tu preferencia');
        $new = $this->trials->select($this->a, $this->basic->id, $old->id, 'Necesita cinco soluciones');
        $this->assertSame($original, $trial->fresh()->getAttributes());
        $this->assertSame('cancelled', $old->fresh()->status);
        $this->assertSame(0, $old->charges()->count());
        $this->assertSame('399.00', $new->amount);
        $this->assertSame(0, $new->charges()->count());
        $this->assertSame($new->id, $this->trials->select($this->a, $this->basic->id, $old->id, 'Reintento')->id);
        $this->assertDatabaseCount('charges', 0);
        $this->assertDatabaseHas('subscription_state_changes', ['subscription_id' => $old->id, 'user_id' => $this->client->id, 'to_status' => 'cancelled']);
        $event = \App\Models\SubscriptionStateChange::where('subscription_id', $old->id)->sole();
        $this->assertSame('trial_preference_replaced', $event->metadata['operation_type']);
        $this->assertSame('Necesita cinco soluciones', $event->metadata['reason']);
        $this->assertSame('cancelled', $event->metadata['after']['status']);
        $this->assertStringContainsString('Necesita cinco soluciones', DB::table('organization_notes')->where('organization_id', $this->a->id)->value('note'));
        $this->get(route('admin.subscription'))->assertOk()->assertSee('Básico');
        $this->expectException(ValidationException::class);
        $this->trials->select($this->a, $old->plan_id, $old->id, 'Formulario antiguo');
    }

    public function test_replacement_http_requires_confirmation_and_correct_organization_role(): void
    {
        \Tests\Fixtures\HistoricalTrialFixture::start($this->a);
        $old = $this->trials->select($this->a, Plan::where('slug', 'agenda')->value('id'));
        $data = ['plan_id' => $this->basic->id, 'previous_selection_id' => $old->id, 'change_reason' => 'Cambio solicitado'];
        $this->actingAs($this->client)->post(route('admin.trial.select'), $data)->assertSessionHasErrors('confirm_replacement');
        $this->post(route('admin.trial.select'), $data + ['confirm_replacement' => 1])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseCount('charges', 0);
        $this->role('organization_editor');
        $this->post(route('admin.trial.select'), $data + ['confirm_replacement' => 1])->assertForbidden();
    }

    public function test_foreign_selection_id_and_invalid_new_plan_leave_existing_order_intact(): void
    {
        \Tests\Fixtures\HistoricalTrialFixture::start($this->a);
        $old = $this->trials->select($this->a, $this->basic->id);
        $this->b->subscriptions()->delete();
        \Tests\Fixtures\HistoricalTrialFixture::start($this->b);
        $foreign = $this->trials->select($this->b, $this->basic->id);
        $this->actingAs($this->client)->post(route('admin.trial.select'), ['plan_id' => Plan::where('slug', 'agenda')->value('id'),
            'previous_selection_id' => $foreign->id, 'change_reason' => 'Intento ajeno', 'confirm_replacement' => 1])->assertSessionHasErrors('plan_id');
        $this->assertSame('suspended', $old->fresh()->status);
        $this->assertSame('suspended', $foreign->fresh()->status);
        try {
            $this->trials->select($this->a, Plan::where('slug', FreeTrial::PLAN)->value('id'), $old->id, 'Plan inválido');
            $this->fail('Trial is not a paid offer');
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            $this->assertSame(0, $old->charges()->count());
            $this->assertSame('suspended', $old->fresh()->status);
            $this->assertDatabaseCount('organization_notes', 0);
        }
    }

    public function test_checkout_operations_even_failed_block_replacement(): void
    {
        \Tests\Fixtures\HistoricalTrialFixture::start($this->a);
        $old = $this->trials->select($this->a, $this->basic->id);
        foreach (['pending', 'processing', 'uncertain', 'completed', 'failed'] as $status) {
            $operation = BillingOperation::create(['id' => (string) Str::uuid(), 'organization_id' => $this->a->id, 'subscription_id' => $old->id,
                'charge_id' => \Tests\Fixtures\HistoricalTrialChargeFixture::create($old)->id, 'provider' => 'mercadopago', 'provider_environment' => 'sandbox',
                'provider_account_id' => 'fixture', 'kind' => 'create_checkout', 'status' => $status,
                'idempotency_key' => (string) Str::uuid(), 'request_data' => []]);
            $this->assertFalse($this->trials->replaceable($old));
            try {
                $this->trials->select($this->a, Plan::where('slug', 'agenda')->value('id'), $old->id, 'Cambio');
                $this->fail('Checkout must block replacement');
            } catch (ValidationException $e) {
                $this->assertSame('suspended', $old->fresh()->status);
                $this->assertDatabaseCount('charges', 1);
            }
            $operation->delete();
        }
    }

    public function test_confirmed_payment_blocks_replacement(): void
    {
        \Tests\Fixtures\HistoricalTrialFixture::start($this->a);
        $old = $this->trials->select($this->a, $this->basic->id);
        $this->pay($old);
        $this->assertFalse($this->trials->replaceable($old->fresh()));
        $this->expectException(ValidationException::class);
        $this->trials->select($this->a, Plan::where('slug', 'agenda')->value('id'), $old->id, 'Cambio');
    }

    public function test_trial_cannot_restart_even_after_expiry(): void
    {
        $trial = \Tests\Fixtures\HistoricalTrialFixture::start($this->a);
        $this->travelTo($trial->trial_ends_at->addDay());
        $this->expectException(ValidationException::class);
        \Tests\Fixtures\HistoricalTrialFixture::start($this->a);
    }

    public function test_database_unique_constraints_backstop_duplicate_requests(): void
    {
        $trial = \Tests\Fixtures\HistoricalTrialFixture::start($this->a);
        $selected = $this->trials->select($this->a, $this->basic->id);
        foreach ([$trial, $selected] as $row) {
            $copy = $row->getAttributes();
            unset($copy['id']);
            try {
                DB::transaction(fn () => DB::table('subscriptions')->insert($copy));
                $this->fail('Unique constraint expected');
            } catch (QueryException $e) {
                $this->assertNotEmpty($e->getMessage());
            }
        }
        $this->assertDatabaseCount('charges', 0);
    }

    public function test_public_resources_are_blocked_when_not_in_paid_plan_but_not_deleted(): void
    {
        $trial = \Tests\Fixtures\HistoricalTrialFixture::start($this->a);
        $menu = $this->ra['menus'];
        $micro = $this->ra['microsites'];
        $this->get(route('menus.public', $menu->slug))->assertOk();
        $this->get(route('microsites.public', $micro->slug))->assertOk();
        $selected = $this->trials->select($this->a, Plan::where('slug', 'agenda')->value('id'));
        $this->pay($selected);
        $this->travelTo($trial->trial_ends_at);
        $this->get(route('menus.public', $menu->slug))->assertStatus(503);
        $this->get(route('microsites.public', $micro->slug))->assertStatus(503);
        $this->assertDatabaseHas('menus', ['id' => $menu->id]);
        $this->assertDatabaseHas('microsites', ['id' => $micro->id]);
    }

    public function test_http_cannot_change_dates_organization_or_price_or_use_trial_as_paid_offer(): void
    {
        \Tests\Fixtures\HistoricalTrialFixture::start($this->a);
        $this->actingAs($this->client);
        foreach (['organization_id' => $this->b->id, 'starts_at' => '2040-01-01', 'amount' => 1] as $key => $value) {
            $this->post(route('admin.trial.select'), ['plan_id' => $this->basic->id, $key => $value])->assertSessionHasErrors($key);
        }
        $this->post(route('admin.trial.select'), ['plan_id' => Plan::where('slug', FreeTrial::PLAN)->value('id')])->assertNotFound();
        $this->assertDatabaseCount('charges', 0);
        $this->assertSame(0, $this->b->subscriptions()->whereNotNull('trial_subscription_id')->count());
        $this->role('organization_editor');
        $this->post(route('admin.trial.select'), ['plan_id' => $this->basic->id])->assertForbidden();
        $exec = User::factory()->create(['internal_role' => 'commercial_executive']);
        $this->actingAs($exec)->post(route('admin.trial.select'), ['plan_id' => $this->basic->id])->assertForbidden();
    }

    public function test_general_subscription_forms_cannot_extend_or_replace_free_trial(): void
    {
        $trial = \Tests\Fixtures\HistoricalTrialFixture::start($this->a);
        try {
            app(BillingService::class)->updateSubscription($trial, ['status' => 'active', 'renews_at' => '2040-01-01']);
            $this->fail('Frozen dates');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('status', $e->errors());
        }
        $selected = app(BillingService::class)->subscribe($this->a, ['plan_id' => $this->basic->id, 'status' => 'active', 'starts_at' => now()]);
        $this->assertFalse($selected->is_current);
        $this->assertNull($selected->paid_through);
        $this->assertSame($trial->id, $this->a->fresh()->currentSubscription->id);
    }

    public function test_executive_can_assist_selection_without_activating_or_confirming_payment(): void
    {
        $trial = \Tests\Fixtures\HistoricalTrialFixture::start($this->a);
        $executive = User::factory()->create(['internal_role' => 'commercial_executive']);
        $this->actingAs($executive)->post(route('admin.subscriptions.store', $this->a),
            ['plan_id' => $this->basic->id, 'status' => 'active', 'starts_at' => '2035-01-01'])->assertSessionHasNoErrors();
        $selected = $this->a->subscriptions()->whereNotNull('trial_subscription_id')->sole();
        $this->assertFalse($selected->is_current);
        $this->assertNull($selected->paid_through);
        $this->assertTrue($selected->starts_at->eq($trial->trial_ends_at));
        $this->assertSame($trial->id, $this->a->fresh()->currentSubscription->id);
        $this->post(route('admin.payments.store', \Tests\Fixtures\HistoricalTrialChargeFixture::create($selected)), [])->assertForbidden();
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_provider_order_requires_accreditation_and_reserves_coverage_once(): void
    {
        config(['mercadopago.enabled' => true, 'mercadopago.environment' => 'sandbox', 'mercadopago.credential_type' => 'test',
            'mercadopago.account_id' => '1001', 'mercadopago.access_token' => 'TEST-fictitious', 'mercadopago.sandbox_organization_ids' => [$this->a->id]]);
        Http::preventStrayRequests();
        $trial = \Tests\Fixtures\HistoricalTrialFixture::start($this->a);
        $selected = $this->trials->select($this->a, $this->basic->id);
        $charge = \Tests\Fixtures\HistoricalTrialChargeFixture::create($selected);
        $id = (string) Str::uuid();
        $operation = BillingOperation::create(['id' => $id, 'organization_id' => $this->a->id, 'charge_id' => $charge->id,
            'provider' => 'mercadopago', 'provider_environment' => 'sandbox', 'provider_account_id' => '1001', 'kind' => 'create_checkout',
            'status' => 'completed', 'idempotency_key' => hash('sha256', $id), 'provider_resource_id' => 'ORD_FICTITIOUS', 'completed_at' => now(),
            'request_data' => ['charge_id' => $charge->id, 'organization_id' => $this->a->id, 'amount_cents' => 39900, 'currency' => 'MXN',
                'concept' => $charge->concept, 'balance_snapshot_cents' => 39900, 'external_reference' => $id, 'checkout_attempt' => 1,
                'provider_result' => ['id' => 'ORD_FICTITIOUS', 'status' => 'created', 'checkout_url' => 'https://example.test/checkout']]]);
        $remote = ['id' => 'ORD_FICTITIOUS', 'status' => 'created', 'external_reference' => $id, 'amount' => '399.00', 'currency' => 'MXN', 'user_id' => '1001', 'live_mode' => false, 'transactions' => ['payments' => []]];
        $reconciliation = app(CheckoutOrderReconciliationService::class);
        $this->assertSame('not_accredited', $reconciliation->reconcileRemote($remote, $operation)->outcome);
        $this->assertNull($selected->fresh()->paid_through);
        $this->assertDatabaseCount('payments', 0);
        $remote['status'] = 'processed';
        $remote['status_detail'] = 'accredited';
        $remote['transactions']['payments'] = [['id' => 'PAY_FICTITIOUS_TRIAL', 'status' => 'processed', 'status_detail' => 'accredited',
            'amount' => '399.00', 'paid_amount' => '399.00', 'date_approved' => now()->toIso8601String(), 'date_last_updated' => now()->toIso8601String(),
            'payment_method' => ['id' => 'visa', 'type' => 'credit_card', 'installments' => 1]]];
        $this->assertSame('reconciled', $reconciliation->reconcileRemote($remote, $operation)->outcome);
        $this->assertSame('already_reconciled', $reconciliation->reconcileRemote($remote, $operation)->outcome);
        $this->assertSame($trial->id, $this->a->fresh()->currentSubscription->id);
        $this->assertTrue($charge->fresh()->period_start->eq($trial->trial_ends_at));
        $this->assertDatabaseCount('payments', 1);
        $this->assertDatabaseCount('charges', 1);
    }

    public function test_commercial_list_and_eager_loading_show_effective_trial_then_paid_contract(): void
    {
        $trial = \Tests\Fixtures\HistoricalTrialFixture::start($this->a);
        $selected = $this->trials->select($this->a, $this->basic->id);
        $this->pay($selected);
        $this->assertSame('trial', app(ClientOperationsQuery::class)->commercial()->findOrFail($this->a->id)->effective_status);
        $this->assertSame($trial->id, Organization::with('currentSubscription')->findOrFail($this->a->id)->currentSubscription->id);
        $this->travelTo($trial->trial_ends_at);
        $this->assertSame('active', app(ClientOperationsQuery::class)->commercial()->findOrFail($this->a->id)->effective_status);
        $this->assertSame($selected->id, Organization::with('currentSubscription')->findOrFail($this->a->id)->currentSubscription->id);
    }

    public function test_trial_capacities_cannot_be_changed_through_existing_tier_endpoint(): void
    {
        $trial = \Tests\Fixtures\HistoricalTrialFixture::start($this->a);
        $this->actingAs($this->client);
        $this->post(route('admin.loyalty.capacity.change'), ['tier' => 'essential', 'confirmed' => 1])->assertSessionHasErrors('tier');
        $this->get(route('admin.loyalty.capacity'))->assertOk()->assertSee('Tu prueba incluye Fidelización sin límite contractual');
        $this->assertSame('unlimited', app(LoyaltyCommercial::class)->profile($this->a)['tier']);
        $this->assertTrue($trial->fresh()->trial_ends_at->eq(now()->addDays(30)));
    }
}
