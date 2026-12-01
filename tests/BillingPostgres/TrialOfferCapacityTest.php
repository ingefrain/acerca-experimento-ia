<?php

namespace Tests\BillingPostgres;

use App\Models\{BillingOperation, CommercialSolution, LoyaltyCustomer, Microsite, Organization, Plan, StaffMember};
use App\Services\{AgendaTransaction, CommercialCatalogInitializer, CommercialTerms, FreeTrial, ManualPaymentApplicationService, TrialOfferCapacity};
use Illuminate\Support\Facades\{Artisan, DB, Http};
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class TrialOfferCapacityTest extends TestCase
{
    private array $original;
    private string $schema;
    private Organization $organization;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('pgsql', DB::getDriverName());
        $this->assertSame(getenv('ACERCA_TRIAL_REGRESSION_SCHEMA') ? 'acerca_loyalty_dev' : 'acerca_test', DB::selectOne('select current_database() as name')->name);
        $this->original = config('database.connections.pgsql');
        $this->schema = (getenv('ACERCA_TRIAL_REGRESSION_SCHEMA') ? 'loyalty_requests_test_' : 'billing_test_').bin2hex(random_bytes(6));
        DB::statement('CREATE SCHEMA "'.$this->schema.'"');
        config(['database.connections.pgsql.search_path' => $this->schema]);
        DB::purge('pgsql');
        $this->assertSame($this->schema, DB::selectOne('select current_schema() as name')->name);
        $this->assertSame(0, Artisan::call('migrate', ['--database' => 'pgsql', '--force' => true]));
        app(CommercialCatalogInitializer::class)->initialize();
        app(CommercialCatalogInitializer::class)->initializeOffers(true, true);
        $this->organization = Organization::create(['name' => 'Capacidades ficticias', 'slug' => 'capacity-fixture']);
        Http::preventStrayRequests();
    }

    protected function tearDown(): void
    {
        if (isset($this->schema)) {
            while (DB::transactionLevel() > 0) DB::rollBack();
            DB::statement('DROP SCHEMA "'.$this->schema.'" CASCADE');
            config(['database.connections.pgsql' => $this->original]);
            DB::purge('pgsql');
        }
        parent::tearDown();
    }

    private function offer(string $slug): int { return Plan::where('slug', $slug)->sole()->id; }

    private function usage(string $module, int $count, ?Organization $organization = null, bool $active = true): void
    {
        $organization ??= $this->organization;
        for ($i = 0; $i < $count; $i++) {
            $data = ['organization_id' => $organization->id, 'is_active' => $active];
            match ($module) {
                'appointments' => StaffMember::create($data + ['name' => 'Profesional ficticio '.$i]),
                'loyalty' => LoyaltyCustomer::create($data + ['name' => 'Consumidor ficticio '.$i, 'phone_normalized' => str_pad((string) $i, 10, '0', STR_PAD_LEFT)]),
                'product-sheets' => Microsite::create($data + ['title' => 'Obra ficticia '.$i, 'slug' => 'obra-'.$organization->id.'-'.$i.($active ? '-active' : '-inactive'), 'kind' => 'product']),
            };
        }
    }

    private function rejection(callable $action, string $field = 'plan_id'): string
    {
        try { $action(); $this->fail('Expected incompatible target'); }
        catch (ValidationException $error) {
            $this->assertArrayHasKey($field, $error->errors());
            return implode(' ', $error->errors()[$field]);
        }
    }

    public static function excess(): array
    {
        return [
            'staff' => ['appointments', 2, 'agenda-superior', 'agenda', 1],
            'customers' => ['loyalty', 501, 'fidelizacion-ilimitado', 'fidelizacion-esencial', 500],
            'products' => ['product-sheets', 101, 'fichas-superior', 'fichas-esencial', 100],
        ];
    }

    #[DataProvider('excess')]
    public function test_all_three_entry_points_reject_excess_without_mutation(string $module, int $used, string $source, string $target, int $limit): void
    {
        $trial = app(FreeTrial::class)->start($this->organization, $this->offer($source));
        $future = app(FreeTrial::class)->select($this->organization, $this->offer($source));
        $this->usage($module, $used);
        $before = $trial->getAttributes();
        $snapshot = $trial->solutions()->get()->toJson();
        $charges = DB::table('charges')->get()->toJson();
        $message = $this->rejection(fn () => app(FreeTrial::class)->changeOffer($this->organization, $this->offer($target), 1, 'Reducir capacidad'), 'trial_offer_plan_id');
        $this->assertStringContainsString("utilizas $used", $message);
        $this->assertStringContainsString("permitido es $limit", $message);
        $this->rejection(fn () => app(FreeTrial::class)->select($this->organization, $this->offer($target), $future->id, 'Sustituir selección'));
        $this->assertSame($before, $trial->fresh()->getAttributes());
        $this->assertSame($snapshot, $trial->solutions()->get()->toJson());
        $this->assertSame($charges, DB::table('charges')->get()->toJson());
        $this->assertSame('suspended', $future->fresh()->status);
        $this->assertSame(1, DB::table('organization_notes')->count());
        // First selection is also rejected, without relying on a previous order.
        $other = Organization::create(['name' => 'Otro negocio ficticio', 'slug' => 'other-capacity']);
        app(FreeTrial::class)->start($other, $this->offer($source));
        $this->usage($module, $used, $other);
        $this->rejection(fn () => app(FreeTrial::class)->select($other, $this->offer($target)));
        $this->assertSame(0, $other->charges()->count());
        $this->assertSame(0, DB::table('payments')->count());
    }

    public function test_compatible_bundle_at_boundary_preserves_trial_and_future_independence(): void
    {
        $trial = app(FreeTrial::class)->start($this->organization, $this->offer('pro'));
        $this->usage('appointments', 1);
        $this->usage('loyalty', 500);
        $first = app(FreeTrial::class)->select($this->organization, $this->offer('pro'));
        $next = app(FreeTrial::class)->select($this->organization, $this->offer('basico'), $first->id, 'Selección compatible');
        $this->assertSame('cancelled', $first->fresh()->status);
        $this->assertSame(0, $first->charges()->count());
        $this->assertSame(0, $next->charges()->count());
        $this->assertSame($next->id, app(FreeTrial::class)->select($this->organization, $this->offer('basico'))->id);
        $this->assertSame($this->offer('pro'), $trial->fresh()->trial_offer_plan_id);
        app(FreeTrial::class)->changeOffer($this->organization, $this->offer('basico'), 1, 'Evaluación compatible');
        $this->assertTrue($trial->fresh()->trial_ends_at->eq($trial->trial_ends_at));
        $this->assertSame($next->getAttributes(), $next->fresh()->getAttributes());
        $this->assertSame(0, DB::table('charges')->where('status', 'pending')->count());
    }

    public function test_excluded_modules_are_zero_but_general_microsites_do_not_count_as_products(): void
    {
        $trial = app(FreeTrial::class)->start($this->organization, $this->offer('pro'));
        $this->usage('loyalty', 1);
        $message = $this->rejection(fn () => app(FreeTrial::class)->changeOffer($this->organization, $this->offer('agenda'), 1, 'Solución individual'), 'trial_offer_plan_id');
        $this->assertStringContainsString('permitido es 0', $message);
        $this->assertStringContainsString('Fidelización', $message);
        $this->usage('product-sheets', 1);
        $this->assertStringContainsString('Fichas', $this->rejection(fn () => app(FreeTrial::class)->select($this->organization, $this->offer('basico'))));
        Microsite::query()->update(['is_active' => false]);
        Microsite::create(['organization_id' => $this->organization->id, 'title' => 'Micrositio normal', 'slug' => 'normal', 'kind' => 'standard', 'is_active' => true]);
        app(FreeTrial::class)->select($this->organization, $this->offer('basico'));
        $this->assertSame(2, Microsite::count());
        $this->assertSame(1, $trial->fresh()->trial_offer_revision);
    }

    public function test_snapshot_unlimited_undefined_inactive_and_tenant_counts(): void
    {
        $other = Organization::create(['name' => 'Ajeno', 'slug' => 'foreign']);
        $this->usage('appointments', 2, $other);
        $this->usage('appointments', 2, active: false);
        $this->usage('loyalty', 501);
        $snapshot = app(CommercialTerms::class)->freeze(Plan::findOrFail($this->offer('pro')));
        app(AgendaTransaction::class)->run($this->organization->id, fn () => app(TrialOfferCapacity::class)->assertFits($this->organization, $snapshot));
        foreach ($snapshot['solutions'] as &$row) {
            if ($row['commercial_solution_id'] === CommercialSolution::where('slug', 'loyalty')->value('id')) $row['limits'] = [];
        }
        unset($row);
        $this->assertStringContainsString('sin definir', $this->rejection(fn () => app(TrialOfferCapacity::class)->assertFits($this->organization, $snapshot)));
        $this->assertSame(501, $this->organization->loyaltyCustomers()->count());
    }

    public function test_later_growth_is_detected_against_frozen_selection_without_touching_money(): void
    {
        app(FreeTrial::class)->start($this->organization, $this->offer('pro'));
        $future = app(FreeTrial::class)->select($this->organization, $this->offer('basico'));
        $snapshot = ['solutions' => $future->solutions()->get()->map(fn ($row) => ['commercial_solution_id' => $row->commercial_solution_id, 'limits' => (array) $row->limits])->all()];
        $this->usage('appointments', 2);
        // A later catalogue edit must not change the already selected capacity.
        Plan::findOrFail($this->offer('basico'))->solutions()->whereHas('commercialSolution', fn ($q) => $q->where('slug', 'appointments'))->update(['limits' => ['staff_count' => 10]]);
        $before = $future->getAttributes();
        $this->assertStringContainsString('permitido es 1', $this->rejection(fn () => app(AgendaTransaction::class)->run($this->organization->id,
            fn () => app(TrialOfferCapacity::class)->assertFits($this->organization, $snapshot))));
        $this->assertSame($before, $future->fresh()->getAttributes());
        $this->assertSame(0, $future->charges()->count());
        $this->assertSame(0, DB::table('payments')->count());
    }

    public function test_started_checkout_still_blocks_replacement(): void
    {
        app(FreeTrial::class)->start($this->organization, $this->offer('pro'));
        $future = app(FreeTrial::class)->select($this->organization, $this->offer('basico'));
        \Tests\Fixtures\HistoricalTrialChargeFixture::create($future);
        BillingOperation::create(['id' => (string) Str::uuid(), 'organization_id' => $this->organization->id, 'charge_id' => $future->charges()->sole()->id,
            'kind' => 'create_checkout', 'status' => 'uncertain', 'provider' => 'mercadopago', 'provider_environment' => 'sandbox', 'provider_account_id' => 'fixture', 'idempotency_key' => 'fixture-operation', 'request_data' => []]);
        $this->assertStringContainsString('conciliación', $this->rejection(fn () => app(FreeTrial::class)->select($this->organization, $this->offer('pro'), $future->id, 'No permitido')));
        $this->assertSame('pending', $future->charges()->sole()->status);
    }

    public function test_compatible_approved_fixture_is_applied_once_without_changing_payment_flow(): void
    {
        $trial = app(FreeTrial::class)->start($this->organization, $this->offer('pro'));
        $this->usage('appointments', 1);
        $future = app(FreeTrial::class)->select($this->organization, $this->offer('basico'));
        \Tests\Fixtures\HistoricalTrialChargeFixture::create($future);
        $data = ['amount' => $future->amount, 'paid_at' => now()->toIso8601String(), 'payment_method' => 'mercadopago', 'concept' => 'Pago ficticio aislado',
            'provider' => 'mercadopago', 'provider_environment' => 'sandbox', 'provider_account_id' => 'fixture', 'provider_payment_id' => 'capacity-payment',
            'provider_status' => 'approved', 'provider_updated_at' => now()->toIso8601String()];
        $service = app(ManualPaymentApplicationService::class);
        $first = $service->registerProviderAndApply($future->charges()->sole(), $data);
        $again = $service->registerProviderAndApply($future->charges()->sole(), $data);
        $this->assertSame($first->payment->id, $again->payment->id);
        $this->assertSame(1, DB::table('payments')->count());
        $this->assertSame('paid', $future->charges()->sole()->status);
        $this->assertTrue($future->fresh()->starts_at->eq($trial->trial_ends_at));
        $this->assertSame($trial->id, $this->organization->fresh()->currentSubscription->id);
        $this->rejection(fn () => app(FreeTrial::class)->select($this->organization, $this->offer('pro'), $future->id, 'Pago ya confirmado'));
    }

    private function checkoutFixture(\App\Models\Subscription $future): array
    {
        config(['mercadopago.enabled' => true, 'mercadopago.environment' => 'sandbox', 'mercadopago.account_id' => '1001',
            'mercadopago.access_token' => 'TEST-isolated-fixture', 'mercadopago.credential_type' => 'test',
            'mercadopago.sandbox_organization_ids' => [$this->organization->id]]);
        $charge = \Tests\Fixtures\HistoricalTrialChargeFixture::create($future);
        $id = (string) Str::uuid();
        $operation = BillingOperation::create(['id' => $id, 'organization_id' => $this->organization->id, 'charge_id' => $charge->id,
            'provider' => 'mercadopago', 'provider_environment' => 'sandbox', 'provider_account_id' => '1001', 'kind' => 'create_checkout',
            'status' => 'completed', 'idempotency_key' => hash('sha256', $id), 'provider_resource_id' => 'ORDER-FIXTURE', 'completed_at' => now(),
            'request_data' => ['charge_id' => $charge->id, 'organization_id' => $this->organization->id, 'amount_cents' => \App\Services\Money::cents($future->amount),
                'currency' => 'MXN', 'external_reference' => $id]]);
        $order = ['id' => 'ORDER-FIXTURE', 'external_reference' => $id, 'status' => 'processed', 'status_detail' => 'accredited',
            'total_amount' => $future->amount, 'currency' => 'MXN', 'user_id' => '1001', 'live_mode' => false,
            'transactions' => ['payments' => [['id' => 'PAYMENT-FIXTURE', 'status' => 'approved', 'status_detail' => 'accredited',
                'amount' => $future->amount, 'paid_amount' => $future->amount, 'date_approved' => now()->toIso8601String(),
                'date_last_updated' => now()->toIso8601String(), 'payment_method' => ['type' => 'credit_card', 'id' => 'visa']]]]];
        Http::fake(fn (\Illuminate\Http\Client\Request $request) => match (parse_url($request->url(), PHP_URL_PATH)) {
            '/users/me' => Http::response(['id' => 1001, 'live_mode' => false]),
            '/v1/orders/ORDER-FIXTURE' => Http::response($order),
            default => Http::response([], 500),
        });
        return [$charge, $operation];
    }

    private function orderEvent(string $identity): \App\Models\BillingEvent
    {
        return app(\App\Billing\BillingEventInbox::class)->receive('order', 'ORDER-FIXTURE', $identity, action: 'order.processed');
    }

    #[DataProvider('excess')]
    public function test_approved_order_activates_later_excess_preserving_data_and_enforcing_future_limits(string $module, int $used, string $source, string $target, int $limit): void
    {
        $trial = app(FreeTrial::class)->start($this->organization, $this->offer($source));
        $future = app(FreeTrial::class)->select($this->organization, $this->offer($target));
        $snapshot = $future->solutions()->get()->toJson();
        $this->usage($module, $used);
        $tables = ['staff_members', 'appointments', 'loyalty_customers', 'loyalty_cards', 'loyalty_visits', 'loyalty_rewards', 'microsites'];
        $before = [];
        foreach ($tables as $table) $before[$table] = DB::table($table)->orderBy('id')->get()->toJson();
        [$charge] = $this->checkoutFixture($future);
        foreach (['first-approved-event', 'repeated-approved-event'] as $identity) {
            $event = $this->orderEvent($identity);
            app(\App\Billing\MercadoPagoEventProcessor::class)->process($event->id);
            $this->assertSame('processed', $event->fresh()->status, $event->fresh()->last_error ?? '');
        }
        $this->assertSame(1, DB::table('payments')->count());
        $this->assertSame('paid', $charge->fresh()->status);
        $this->assertSame('active', $future->fresh()->status);
        $this->assertSame($snapshot, $future->solutions()->get()->toJson());
        foreach ($before as $table => $json) $this->assertSame($json, DB::table($table)->orderBy('id')->get()->toJson());
        $this->travelTo($trial->trial_ends_at->subSecond());
        $this->assertSame($trial->id, $this->organization->fresh()->currentSubscription->id);
        $this->travelTo($trial->trial_ends_at);
        $this->assertSame($future->id, $this->organization->fresh()->currentSubscription->id);
        $this->assertTrue(app(\App\Services\SubscriptionStatusService::class)->canWrite($this->organization->fresh()));
        $this->assertTrue($future->fresh()->starts_at->eq($trial->trial_ends_at));
        $this->assertTrue($future->fresh()->paid_through->eq($trial->trial_ends_at->addMonthNoOverflow()));
        $organization = $this->organization->fresh();
        if ($module === 'appointments') {
            $this->assertSame($limit, app(\App\Services\AgendaStaffCapacity::class)->summary($organization)['capacity']);
            $service = app(\App\Services\AgendaConfigurationService::class);
            $this->rejection(fn () => $service->saveResource(new StaffMember, ['organization_id' => $organization->id, 'name' => 'Alta bloqueada', 'is_active' => true]), 'is_active');
            $inactive = StaffMember::create(['organization_id' => $organization->id, 'name' => 'Inactivo', 'is_active' => false]);
            $this->rejection(fn () => $service->toggle($inactive, ['is_active' => true]), 'is_active');
            $existing = StaffMember::where('is_active', true)->firstOrFail();
            $service->saveResource($existing, ['organization_id' => $organization->id, 'name' => 'Profesional conservado', 'is_active' => true]);
            $this->assertSame('Profesional conservado', $existing->fresh()->name);
            $this->assertFalse($inactive->fresh()->is_active);
        } elseif ($module === 'loyalty') {
            $service = app(\App\Services\LoyaltyCommercial::class);
            $this->assertSame($limit, $service->profile($organization)['capacity']);
            $this->rejection(fn () => $service->register($organization, 'Alta bloqueada', '5512345678'), 'capacity');
            $inactive = LoyaltyCustomer::create(['organization_id' => $organization->id, 'name' => 'Inactivo', 'phone_normalized' => '5599999999', 'is_active' => false]);
            $this->rejection(fn () => $service->setActive($organization, [$inactive->id], true), 'capacity');
            $this->assertFalse($inactive->fresh()->is_active);
            $user = \App\Models\User::factory()->create();
            $program = \App\Models\LoyaltyProgram::create(['organization_id' => $organization->id, 'name' => 'Programa ficticio', 'primary_color' => '#047857', 'visits_required' => 1]);
            $program->milestones()->create(['organization_id' => $organization->id, 'position' => 1, 'description' => 'Premio ficticio']);
            app(\App\Services\LoyaltyOperations::class)->visit($organization->id, LoyaltyCustomer::where('is_active', true)->firstOrFail()->id, $user->id, (string) Str::uuid());
            $this->assertSame(1, DB::table('loyalty_visits')->count());
            $this->assertSame(1, DB::table('loyalty_rewards')->count());
        } else {
            $service = app(\App\Services\ProductSheetCapacity::class);
            $this->assertSame($limit, $service->summary($organization)['capacity']);
            $this->rejection(fn () => app(AgendaTransaction::class)->run($organization->id, fn () => $service->validateWrite($organization, new Microsite, ['kind' => 'product', 'is_active' => true])), 'is_active');
            $inactive = Microsite::create(['organization_id' => $organization->id, 'title' => 'Retirada', 'slug' => 'retirada', 'kind' => 'product', 'is_active' => false]);
            $this->rejection(fn () => app(AgendaTransaction::class)->run($organization->id, fn () => $service->validateWrite($organization, $inactive, ['is_active' => true])), 'is_active');
            $existing = Microsite::where('is_active', true)->firstOrFail();
            app(AgendaTransaction::class)->run($organization->id, fn () => $service->validateWrite($organization, $existing, ['is_active' => true]));
            $this->assertFalse($inactive->fresh()->is_active);
        }
    }

    public function test_technical_failure_keeps_order_event_recoverable_and_retry_records_one_payment(): void
    {
        $trial = app(FreeTrial::class)->start($this->organization, $this->offer('pro'));
        $future = app(FreeTrial::class)->select($this->organization, $this->offer('basico'));
        [$charge] = $this->checkoutFixture($future);
        $coverage = app(\App\Services\ContractualCoverageService::class);
        $this->partialMock(\App\Services\ContractualCoverageService::class, function (\Mockery\MockInterface $mock) use ($coverage) {
            $mock->shouldReceive('periodEnd')->andReturnUsing(fn ($subscription, $start) => $coverage->periodEnd($subscription, $start));
            $mock->shouldReceive('apply')->once()->andThrow(new \RuntimeException('isolated-technical-failure'));
        });
        $event = $this->orderEvent('recoverable-fixture');
        app(\App\Billing\MercadoPagoEventProcessor::class)->process($event->id);
        $this->assertSame('failed', $event->fresh()->status);
        $this->assertSame('processing_failed', $event->fresh()->last_error);
        $this->assertSame(0, DB::table('payments')->count());
        $this->assertSame('pending', $charge->fresh()->status);
        $this->assertSame($trial->id, $this->organization->fresh()->currentSubscription->id);
        $this->assertFalse($future->fresh()->is_current);
        app()->instance(\App\Services\ContractualCoverageService::class, $coverage);
        $this->travelTo($event->fresh()->available_at->addSecond());
        app(\App\Billing\MercadoPagoEventProcessor::class)->process($event->id);
        $this->assertSame('processed', $event->fresh()->status, $event->fresh()->last_error ?? '');
        $this->assertSame(2, $event->fresh()->attempts);
        $duplicate = $this->orderEvent('duplicate-after-recovery');
        app(\App\Billing\MercadoPagoEventProcessor::class)->process($duplicate->id);
        $this->assertSame('processed', $duplicate->fresh()->status);
        $this->assertSame(1, DB::table('payments')->count());
        $this->assertSame('paid', $charge->fresh()->status);
        $this->assertSame(1, $future->charges()->whereNotNull('period_start')->count());
    }

    public function test_selection_reads_usage_committed_while_waiting_for_organization_lock(): void
    {
        app(FreeTrial::class)->start($this->organization, $this->offer('pro'));
        $future = app(FreeTrial::class)->select($this->organization, $this->offer('pro'));
        DB::beginTransaction();
        $this->organization->newQuery()->whereKey($this->organization->id)->lockForUpdate()->firstOrFail();
        $connection = config('database.connections.pgsql');
        $connection['application_name'] = $name = 'capacity_wait_'.bin2hex(random_bytes(4));
        $worker = new Process([PHP_BINARY, base_path('tests/Support/trial-selection-worker.php')], base_path(), ['APP_ENV' => 'testing']);
        $worker->setInput(json_encode(['connection' => $connection, 'organization_id' => $this->organization->id, 'plan_id' => $this->offer('basico'), 'previous_id' => $future->id]));
        if (getenv('ACERCA_TRIAL_REGRESSION_SCHEMA')) {
            $worker = new Process([PHP_BINARY, base_path('tests/Support/trial-intention-worker.php')], base_path());
            $worker->setInput(json_encode(['schema' => $this->schema, 'name' => $name, 'now' => now()->toIso8601String(), 'organization' => $this->organization->id, 'action' => 'select', 'plan' => $this->offer('basico'), 'selection' => $future->id]));
        }
        try {
            $worker->setTimeout(25)->start();
            $waiting = 0; $deadline = microtime(true) + 15;
            while (! $waiting && microtime(true) < $deadline) {
                DB::select('select pg_stat_clear_snapshot()');
                $waiting = (int) DB::selectOne("select count(*) as total from pg_stat_activity where application_name = ? and wait_event_type = 'Lock'", [$name])->total;
                if (! $waiting) usleep(50000);
            }
            $this->assertSame(1, $waiting);
            $this->usage('appointments', 2);
            DB::commit();
            $this->assertSame(0, $worker->wait(), $worker->getErrorOutput());
            $this->assertSame(getenv('ACERCA_TRIAL_REGRESSION_SCHEMA') ? 'rejected' : 'stale', getenv('ACERCA_TRIAL_REGRESSION_SCHEMA') ? trim($worker->getOutput()) : json_decode($worker->getOutput(), true)['result']);
            $this->assertSame('suspended', $future->fresh()->status);
            $this->assertSame(0, $future->charges()->count());
            $this->assertSame(0, DB::table('charges')->count());
        } finally {
            while (DB::transactionLevel() > 0) DB::rollBack();
            if ($worker->isRunning()) $worker->stop();
        }
    }
}
