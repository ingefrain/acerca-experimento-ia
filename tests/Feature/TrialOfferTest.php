<?php

namespace Tests\Feature;

use App\Models\{Organization, Plan, User};
use App\Services\{AgendaStaffCapacity, CommercialCatalogInitializer, FreeTrial, LoyaltyCommercial, ProductSheetCapacity};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class TrialOfferTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app(CommercialCatalogInitializer::class)->initialize();
        app(CommercialCatalogInitializer::class)->initializeOffers(true, true);
    }

    private function organization(string $slug = 'trial-offer'): Organization
    {
        return Organization::create(['name' => 'Prueba ficticia', 'slug' => $slug]);
    }

    private function offer(string $slug): int { return Plan::where('slug', $slug)->sole()->id; }

    private function solutions($subscription): array
    {
        $result = [];
        foreach ($subscription->solutions()->with('commercialSolution')->get() as $row) $result[$row->commercialSolution->slug] = (array) $row->limits;
        ksort($result);
        return $result;
    }

    public function test_final_packages_and_individual_capacities_are_idempotent(): void
    {
        $before = DB::table('plan_solutions')->orderBy('id')->get()->toJson();
        app(CommercialCatalogInitializer::class)->initializeOffers(true, true);
        $this->assertSame($before, DB::table('plan_solutions')->orderBy('id')->get()->toJson());
        foreach (['basico' => [399, CommercialCatalogInitializer::BASIC_SOLUTIONS], 'pro' => [799, CommercialCatalogInitializer::PRO_SOLUTIONS]] as $slug => [$price, $expected]) {
            $plan = Plan::find($this->offer($slug)); ksort($expected);
            $this->assertSame(number_format($price, 2, '.', ''), $plan->price);
            $this->assertSame($expected, $this->solutions($plan));
            $this->assertCount(6, $expected);
            $this->assertArrayNotHasKey('menu', $expected);
            $this->assertArrayNotHasKey('product-sheets', $expected);
        }
        foreach (CommercialCatalogInitializer::OFFERS as $slug => $offer) {
            $plan = Plan::find($this->offer($slug));
            $this->assertSame(number_format($offer['price'], 2, '.', ''), $plan->price);
            $this->assertSame($offer['capacity'], $plan->solutions()->sole()->limits->{$offer['metric']});
        }
    }

    public function test_only_selected_solutions_are_enabled_without_orders_and_dates_do_not_change(): void
    {
        $org = $this->organization();
        $trial = app(FreeTrial::class)->start($org, $this->offer('agenda'));
        $this->assertTrue($trial->trial_ends_at->eq($trial->starts_at->addDays(30)));
        $this->assertSame(['appointments' => ['staff_count' => 1]], $this->solutions($trial));
        $this->assertSame(1, app(AgendaStaffCapacity::class)->summary($org)['capacity']);
        $user = User::factory()->create(); $org->users()->attach($user, ['role' => 'organization_admin', 'is_active' => true]);
        $this->actingAs($user);
        $this->get(route('admin.appointments.index'))->assertOk();
        $this->get(route('admin.loyalty.index'))->assertForbidden();
        $page = $this->get(route('admin.subscription'))->assertOk()->assertSee('Tu oferta en evaluación')->assertSee('Agenda Esencial')->assertDontSee('Acceso completo hasta');
        if ($directory = getenv('ACERCA_ONBOARDING_PREVIEW')) {
            $html = \Tests\Fixtures\VisualPageExporter::render($page->getContent(), []);
            file_put_contents($directory.'/evaluation.html', str_replace('/assets/', 'http://localhost/acerca/site/public/assets/', $html));
        }
        $future = app(FreeTrial::class)->select($org, $this->offer('basico'));
        $originalFuture = $future->getAttributes(); $futureSolutions = $future->solutions()->get()->toJson();
        $end = $trial->trial_ends_at;
        $this->post(route('admin.trial.offer'), ['trial_offer_plan_id' => $this->offer('fidelizacion-esencial'), 'revision' => 1, 'reason' => 'Evaluar fidelización', 'confirm' => 1])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame($originalFuture, $future->fresh()->getAttributes());
        $this->assertSame($futureSolutions, $future->solutions()->get()->toJson());
        $this->assertTrue($trial->fresh()->trial_ends_at->eq($end));
        $this->assertSame(['loyalty' => ['active_customers' => 500]], $this->solutions($trial));
        $this->assertSame(500, app(LoyaltyCommercial::class)->profile($org->fresh())['capacity']);
        $this->get(route('admin.appointments.index'))->assertOk(); // retained history
        $this->get(route('admin.staff.create'))->assertForbidden();
        $this->post(route('admin.staff.store'), ['name' => 'Manipulado', 'is_active' => 1])->assertForbidden();
        $this->assertDatabaseCount('charges', 0); $this->assertDatabaseCount('payments', 0);
        $this->assertSame(2, DB::table('organization_notes')->count());
        $history = json_decode(substr(DB::table('organization_notes')->orderByDesc('id')->value('note'), strlen('Oferta de prueba: ')), true);
        $this->assertSame($user->id, DB::table('organization_notes')->orderByDesc('id')->value('user_id'));
        $this->assertSame(1, $history['before']['revision']);
        $this->assertSame(1, $history['before']['solutions'][0]['limits'] ? json_decode($history['before']['solutions'][0]['limits'], true)['staff_count'] : null);
    }

    public function test_future_replacement_never_changes_evaluation_and_repeat_change_is_idempotent(): void
    {
        $org = $this->organization(); $trials = app(FreeTrial::class);
        $trial = $trials->start($org, $this->offer('pro')); $before = $trial->getAttributes(); $snapshot = $trial->solutions()->get()->toJson();
        $this->assertNull($this->solutions($trial)['loyalty']['active_customers']);
        $first = $trials->select($org, $this->offer('agenda'));
        $trials->select($org, $this->offer('basico'), $first->id, 'Cambio futuro');
        $this->assertSame($before, $trial->fresh()->getAttributes()); $this->assertSame($snapshot, $trial->solutions()->get()->toJson());
        $trials->changeOffer($org, $this->offer('fichas-esencial'), 1, 'Probar fichas');
        $trials->changeOffer($org, $this->offer('fichas-esencial'), 1, 'Petición repetida');
        $this->assertSame(2, $trial->fresh()->trial_offer_revision);
        $this->assertSame(100, app(ProductSheetCapacity::class)->summary($org->fresh())['capacity']);
        $this->assertSame(['product-sheets' => ['active_product_sheets' => 100]], $this->solutions($trial));
        $this->assertSame(0, DB::table('charges')->where('status', 'pending')->count());
        $this->assertSame(0, DB::table('charges')->where('status', 'cancelled')->count());
        try { $trials->changeOffer($org, $this->offer('agenda'), 1, 'Solicitud obsoleta'); $this->fail('Stale revision'); }
        catch (ValidationException $error) { $this->assertArrayHasKey('trial_offer_plan_id', $error->errors()); }
    }

    public function test_history_expiry_and_tenant_permissions_are_preserved(): void
    {
        $org = $this->organization(); $historical = \Tests\Fixtures\HistoricalTrialFixture::start($org); $snapshot = $historical->solutions()->get()->toJson();
        app(CommercialCatalogInitializer::class)->initializeOffers(true, true);
        $this->assertSame($snapshot, $historical->solutions()->get()->toJson());
        $this->assertNull($historical->trial_offer_plan_id);
        $other = $this->organization('other'); $trial = app(FreeTrial::class)->start($other, $this->offer('agenda'));
        $user = User::factory()->create(); $org->users()->attach($user, ['role' => 'organization_editor', 'is_active' => true]);
        $this->actingAs($user)->post(route('admin.trial.offer'), ['trial_offer_plan_id' => $this->offer('pro'), 'revision' => 1, 'reason' => 'No autorizado', 'confirm' => 1])->assertForbidden();
        $this->actingAs(User::factory()->create(['internal_role' => 'commercial_executive']))->get(route('admin.appointments.index'))->assertForbidden();
        $this->travelTo($trial->trial_ends_at->addSecond());
        $this->assertFalse(app(\App\Services\SubscriptionStatusService::class)->canUseSolution($other->fresh(), 'appointments'));
        $trial->update(['is_current' => false]);
        $this->assertFalse(app(\App\Services\SubscriptionStatusService::class)->canUseSolution($other->fresh(), 'appointments'));
        $this->assertDatabaseCount('charges', 0); $this->assertDatabaseCount('payments', 0);
        try { app(FreeTrial::class)->start($other, $this->offer('basico')); $this->fail('Second trial'); }
        catch (ValidationException $error) { $this->assertArrayHasKey('plan_id', $error->errors()); }
    }

    public function test_final_catalog_retires_old_packages_without_touching_contracts(): void
    {
        $org = $this->organization(); $pro = Plan::find($this->offer('pro'));
        $menu = \App\Models\CommercialSolution::where('slug', 'menu')->sole();
        $pro->solutions()->create(['commercial_solution_id' => $menu->id, 'limits' => ['menu_views_monthly' => 20000]]);
        $old = app(\App\Services\BillingService::class)->subscribe($org, ['plan_id' => $pro->id, 'status' => 'active', 'starts_at' => now()->subDay()]);
        $before = $old->getAttributes(); $snapshot = $old->solutions()->get()->toJson();
        foreach (['presencia', 'conversion'] as $slug) Plan::create(['name' => $slug, 'slug' => $slug, 'price' => 100, 'currency' => 'MXN', 'billing_interval' => 'monthly', 'is_active' => true]);
        app(CommercialCatalogInitializer::class)->initializeOffers(true, true);
        $this->assertSame($before, $old->fresh()->getAttributes()); $this->assertSame($snapshot, $old->solutions()->get()->toJson());
        $this->assertFalse(Plan::where('slug', 'presencia')->sole()->is_active);
        $this->assertFalse(Plan::where('slug', 'conversion')->sole()->is_active);
        $this->assertArrayNotHasKey('menu', $this->solutions($pro));
        $this->assertNull($this->solutions($pro)['loyalty']['active_customers']);
        $this->assertDatabaseCount('charges', 0); $this->assertDatabaseCount('payments', 0);
    }

    public function test_reduced_evaluation_is_rejected_without_changing_excess_records_or_coverage(): void
    {
        $org = $this->organization(); $trials = app(FreeTrial::class);
        $trial = $trials->start($org, $this->offer('pro'));
        for ($i = 0; $i < 2; $i++) \App\Models\StaffMember::create(['organization_id' => $org->id, 'name' => 'Profesional '.$i, 'is_active' => true]);
        $rows = [];
        for ($i = 0; $i < 501; $i++) $rows[] = ['organization_id' => $org->id, 'name' => 'Ficticio '.$i, 'phone_normalized' => '000000'.str_pad((string) $i, 4, '0', STR_PAD_LEFT), 'is_active' => true];
        DB::table('loyalty_customers')->insert($rows);
        $before = $trial->solutions()->get()->toJson();
        try { $trials->changeOffer($org, $this->offer('basico'), 1, 'Probar Básico'); $this->fail('Excess capacity'); }
        catch (ValidationException $error) {
            $this->assertCount(2, $error->errors()['trial_offer_plan_id']);
        }
        $this->assertSame(2, $org->staffMembers()->count()); $this->assertSame(501, $org->loyaltyCustomers()->count());
        $this->assertSame($before, $trial->solutions()->get()->toJson());
        $this->assertSame(1, $trial->fresh()->trial_offer_revision);
        $user = User::factory()->create();
        $org->users()->attach($user, ['role' => 'organization_admin', 'is_active' => true]);
        $this->actingAs($user)->from(route('admin.subscription'))->post(route('admin.trial.offer'), [
            'trial_offer_plan_id' => $this->offer('basico'), 'revision' => 1, 'reason' => 'Reducir oferta', 'confirm' => 1,
        ])->assertRedirect(route('admin.subscription'))->assertSessionHasErrors('trial_offer_plan_id');
        $this->get(route('admin.subscription'))->assertOk()->assertSee('utilizas 2; el límite permitido es 1')
            ->assertSee('utilizas 501; el límite permitido es 500');
        $this->assertTrue($trial->fresh()->trial_ends_at->eq($trial->trial_ends_at));
        $this->assertDatabaseCount('charges', 0);
    }

    public function test_advance_payment_and_evaluation_change_remain_independent(): void
    {
        $org = $this->organization(); $trials = app(FreeTrial::class);
        $trial = $trials->start($org, $this->offer('agenda'));
        $future = $trials->select($org, $this->offer('basico')); $charge = \Tests\Fixtures\HistoricalTrialChargeFixture::create($future);
        app(\App\Services\ManualPaymentApplicationService::class)->registerProviderAndApply($charge, [
            'amount' => $future->amount, 'paid_at' => now()->toIso8601String(), 'payment_method' => 'mercadopago',
            'concept' => 'Proveedor ficticio aislado', 'idempotency_key' => 'advance-offer-test', 'provider' => 'mercadopago',
            'provider_environment' => 'sandbox', 'provider_account_id' => 'fixture', 'provider_payment_id' => 'offer-payment',
            'provider_status' => 'approved', 'provider_updated_at' => now()->toIso8601String(),
        ]);
        $paid = $future->fresh()->getAttributes();
        $trials->changeOffer($org, $this->offer('pro'), 1, 'Evaluar Pro');
        $this->assertSame($paid, $future->fresh()->getAttributes());
        $this->assertSame($trial->id, $org->fresh()->currentSubscription->id);
        $this->assertTrue($future->fresh()->starts_at->eq($trial->trial_ends_at));
        $this->assertTrue($trial->fresh()->trial_ends_at->eq($trial->trial_ends_at));
        $this->assertDatabaseCount('charges', 1); $this->assertDatabaseCount('payments', 1);
        try { $trials->select($org, $this->offer('agenda'), $future->id, 'No permitido'); $this->fail('Paid selection'); }
        catch (ValidationException $error) { $this->assertArrayHasKey('plan_id', $error->errors()); }
    }

    public function test_missing_offer_and_manipulated_organization_are_rejected(): void
    {
        $org = $this->organization(); $trials = app(FreeTrial::class);
        try { $trials->start($org); $this->fail('Offer required'); }
        catch (ValidationException $error) { $this->assertArrayHasKey('trial_offer_plan_id', $error->errors()); }
        $this->assertSame(0, $org->subscriptions()->count());
        $trial = $trials->start($org, $this->offer('agenda'));
        $user = User::factory()->create(); $org->users()->attach($user, ['role' => 'organization_admin', 'is_active' => true]);
        $other = $this->organization('foreign');
        $fields = ['trial_offer_plan_id' => $this->offer('pro'), 'revision' => 1, 'reason' => 'Manipulación', 'confirm' => 1];
        $this->actingAs($user)->postJson(route('admin.trial.offer'), $fields + ['organization_id' => $other->id])->assertUnprocessable();
        $this->post(route('admin.subscriptions.trial-offer', $org), $fields)->assertForbidden();
        $this->post(route('admin.subscriptions.trial-offer', $other), $fields)->assertNotFound();
        $this->assertSame($this->offer('agenda'), $trial->fresh()->trial_offer_plan_id);
        $this->assertDatabaseCount('charges', 0);
    }
}
