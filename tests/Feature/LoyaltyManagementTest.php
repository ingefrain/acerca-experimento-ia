<?php

namespace Tests\Feature;

use App\Models\CommercialSolution;
use App\Models\LoyaltyCard;
use App\Models\LoyaltyCustomer;
use App\Models\LoyaltyProgram;
use App\Models\LoyaltyReward;
use App\Models\LoyaltyVisit;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\User;
use App\Services\CommercialCapabilities;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Fixtures\VisualPageExporter;
use Tests\TestCase;

class LoyaltyManagementTest extends TestCase
{
    use RefreshDatabase, \Tests\Concerns\CreatesHistoricalPendingReward;

    private Organization $a;

    private Organization $b;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->a = Organization::create(['name' => 'Negocio A', 'slug' => 'negocio-a']);
        $this->b = Organization::create(['name' => 'Negocio B', 'slug' => 'negocio-b']);
        $plan = Plan::create(['name' => 'Fidelización', 'slug' => 'loyalty', 'price' => 100, 'currency' => 'MXN', 'billing_interval' => 'monthly', 'is_active' => true]);
        $solution = CommercialSolution::create(['slug' => 'loyalty'] + CommercialCapabilities::CATALOG['loyalty']);
        foreach ([$this->a, $this->b] as $organization) {
            $subscription = $organization->subscriptions()->create(['plan_id' => $plan->id, 'status' => 'active', 'starts_at' => now()->subDay(),
                'renews_at' => now()->addMonth(), 'amount' => 100, 'currency' => 'MXN', 'billing_interval' => 'monthly']);
            $subscription->solutions()->create(['commercial_solution_id' => $solution->id, 'solution_name_snapshot' => $solution->name, 'limits' => ['active_customers' => 500]]);
            $subscription->forceFill(['commercial_terms_confirmed_at' => now()])->save();
        }
        $this->user = User::factory()->create();
        $this->a->users()->attach($this->user, ['role' => 'organization_admin', 'is_active' => true]);
        $this->actingAs($this->user);
    }

    private function fields(array $overrides = []): array
    {
        return array_replace(['name' => 'Clientes frecuentes', 'primary_color' => '#7C3AED', 'visits_required' => 10,
            'milestones' => [['position' => 5, 'description' => '50% de descuento'], ['position' => 10, 'description' => 'Servicio gratuito']]], $overrides);
    }

    private function program(Organization $organization): LoyaltyProgram
    {
        $program = LoyaltyProgram::create(['organization_id' => $organization->id, 'name' => 'Programa '.$organization->name, 'primary_color' => '#7C3AED', 'visits_required' => 10]);
        foreach ($this->fields()['milestones'] as $row) {
            $program->milestones()->create(['organization_id' => $organization->id] + $row);
        }

        return $program;
    }

    private function visitedProgram(): array
    {
        $program = $this->program($this->a);
        $customer = LoyaltyCustomer::create(['organization_id' => $this->a->id, 'name' => 'Ana', 'phone_normalized' => '3312345678']);
        $card = LoyaltyCard::create(['organization_id' => $this->a->id, 'loyalty_program_id' => $program->id, 'loyalty_customer_id' => $customer->id, 'cycle' => 1, 'visits_required' => 10, 'visits_count' => 5]);
        $visit = LoyaltyVisit::create(['organization_id' => $this->a->id, 'loyalty_card_id' => $card->id, 'position' => 5, 'idempotency_key' => (string) Str::uuid(), 'visited_at' => now()]);
        $milestone = $program->milestones()->where('position', 5)->firstOrFail();
        $reward = LoyaltyReward::create(['organization_id' => $this->a->id, 'loyalty_program_id' => $program->id,
            'loyalty_card_id' => $card->id, 'loyalty_visit_id' => $visit->id, 'loyalty_milestone_id' => $milestone->id, 'position' => 5,
            'description_snapshot' => $milestone->description, 'earned_at' => now()]);

        return [$program, $reward];
    }

    public function test_operational_acceptance_journey_with_fictitious_consumer(): void
    {
        $this->get('/admin/loyalty')->assertOk()->assertSee('Completar configuración');
        $this->put('/admin/loyalty/configuration', $this->fields(['visits_required' => 3,
            'milestones' => [['position' => 2, 'description' => 'Premio ficticio'], ['position' => 3, 'description' => 'Final ficticio']]]))->assertSessionHasNoErrors();
        $phone = '+52 000 000 0099';
        $this->getJson('/admin/loyalty/customers/suggestions?q='.urlencode($phone))
            ->assertOk()->assertJsonPath('normalized_phone', '0000000099')->assertJsonPath('can_create', true)->assertJsonCount(0, 'customers');
        // The phone comes from the preceding search; the only new information is the name.
        $this->post('/admin/loyalty/customers', ['name' => 'Consumidor ficticio de aceptación', 'phone' => $phone])->assertSessionHasNoErrors();
        $customer = LoyaltyCustomer::where('organization_id', $this->a->id)->firstOrFail();
        $url = '/admin/loyalty/customers/'.$customer->id;
        $this->getJson('/admin/loyalty/customers/suggestions?q=0000000099')->assertJsonPath('can_create', false)->assertJsonCount(1, 'customers');
        $this->get($url)->assertOk()->assertSee('Consumidor ficticio de aceptación');
        $this->post($url.'/visits', ['idempotency_key' => (string) Str::uuid()])->assertSessionHasNoErrors();
        $first = LoyaltyVisit::firstOrFail();
        $key = (string) Str::uuid();
        $this->post($url.'/visits', ['idempotency_key' => $key])->assertSessionHas('loyalty_recent_visit');
        $this->assertSame(1, LoyaltyVisit::count());
        $this->post($url.'/visits', ['idempotency_key' => $key, 'confirmed_visit_id' => $first->id])->assertSessionHasNoErrors();
        $reward = LoyaltyReward::firstOrFail();
        $this->assertNotNull($reward->redeemed_at);
        $this->assertSame($key, $reward->redemption_idempotency_key);
        $second = LoyaltyVisit::latest('id')->firstOrFail();
        $this->post($url.'/visits', ['idempotency_key' => (string) Str::uuid(), 'confirmed_visit_id' => $second->id])->assertSessionHasNoErrors();
        $completion = LoyaltyVisit::latest('id')->firstOrFail();
        // Exercise correction of a legacy pending reward; new rewards auto-redeem.
        $this->historicalPending($completion->reward);
        $card = $completion->card;
        $snapshot = $card->scheme_snapshot;
        $this->post($url.'/visits/'.$completion->id.'/void', ['void_reason' => 'Visita accidental ficticia'])->assertSessionHasNoErrors();
        $this->assertSame(2, $card->fresh()->visits_count);
        $this->assertNotNull($completion->reward->fresh()->invalidated_at);
        $this->assertSame($snapshot, $card->fresh()->scheme_snapshot);
        $this->post($url.'/visits', ['idempotency_key' => (string) Str::uuid(), 'confirmed_visit_id' => $second->id])->assertSessionHasNoErrors();
        $this->assertNotNull($card->fresh()->completed_at);
        $this->put('/admin/loyalty/configuration', $this->fields(['name' => 'Esquema nuevo ficticio', 'visits_required' => 4,
            'milestones' => [['position' => 4, 'description' => 'Premio siguiente ficticio']]]))->assertSessionHasNoErrors();
        $this->assertSame($snapshot, $card->fresh()->scheme_snapshot);
        $this->assertSame('Premio ficticio', $reward->fresh()->description_snapshot);
        $last = LoyaltyVisit::whereNull('voided_at')->latest('id')->firstOrFail();
        $this->post($url.'/visits', ['idempotency_key' => (string) Str::uuid(), 'confirmed_visit_id' => $last->id])->assertSessionHasNoErrors();
        $next = $customer->cards()->orderByDesc('cycle')->firstOrFail();
        $this->assertSame(2, $next->cycle);
        $this->assertSame(2, $next->scheme_version);
        $this->assertSame(4, $next->visits_required);
        $state = ['customer_ids' => [$customer->id], 'is_active' => 0, 'confirmed' => 1];
        $this->post('/admin/loyalty/customers/state', $state)->assertSessionHasNoErrors();
        $this->assertFalse($customer->fresh()->is_active);
        $this->post('/admin/loyalty/customers/state', array_replace($state, ['is_active' => 1]))->assertSessionHasNoErrors();
        $this->assertTrue($customer->fresh()->is_active);
        $this->assertSame(2, $customer->cards()->count());
        $this->get('/admin/loyalty/cleanup')->assertOk();
        $this->get($url)->assertOk()->assertSee('Esquema nuevo ficticio')->assertSee('Premio ficticio');
        $this->assertSame(0, LoyaltyCustomer::where('organization_id', $this->b->id)->count());
    }

    public function test_daily_screen_is_default_and_prompts_for_configuration(): void
    {
        $this->get('/admin/loyalty')->assertOk()->assertSee('Clientes registrados')->assertSee('+ Registrar nuevo cliente')->assertSee('Completar configuración');
        $this->get('/admin/loyalty/configuration')->assertOk()->assertSee('Vista previa')->assertSee('Guardar programa');
    }

    public function test_configuration_is_saved_without_creating_cards_or_visits(): void
    {
        $this->put('/admin/loyalty/configuration', $this->fields())->assertRedirect()->assertSessionHasNoErrors();
        $program = LoyaltyProgram::where('organization_id', $this->a->id)->firstOrFail();
        $this->assertSame('Clientes frecuentes', $program->name);
        $this->assertSame([5, 10], $program->milestones()->orderBy('position')->pluck('position')->all());
        $this->put('/admin/loyalty/configuration', $this->fields(['name' => 'Preferidos']))->assertSessionHasNoErrors();
        $this->assertSame(1, LoyaltyProgram::count());
        $this->assertSame(0, LoyaltyCard::count());
        $this->assertSame(0, LoyaltyVisit::count());
        $this->get('/admin/loyalty/configuration')->assertOk()->assertSee('Preferidos')->assertSee('50% de descuento');
    }

    public static function invalidConfigurations(): array
    {
        return [
            [['name' => '   '], 'name'],
            [['primary_color' => 'red; background: url(test)'], 'primary_color'],
            [['visits_required' => 0], 'visits_required'],
            [['visits_required' => 101], 'visits_required'],
            [['milestones' => [['position' => 5, 'description' => 'Uno'], ['position' => 5, 'description' => 'Dos']]], 'milestones.0.position'],
            [['milestones' => [['position' => 11, 'description' => 'Fuera']]], 'milestones.0.position'],
            [['milestones' => [['position' => 5, 'description' => '']]], 'milestones.0.description'],
            [['milestones' => [['position' => 5, 'description' => 'Uno', 'id' => 99]]], 'milestones.0'],
            [['milestones' => 'invalid'], 'milestones'],
        ];
    }

    #[DataProvider('invalidConfigurations')]
    public function test_invalid_configuration_is_rejected_atomically(array $changes, string $field): void
    {
        $this->put('/admin/loyalty/configuration', $this->fields($changes))->assertSessionHasErrors($field);
        $this->assertSame(0, LoyaltyProgram::count());
    }

    public function test_empty_reward_list_is_supported(): void
    {
        $fields = $this->fields();
        unset($fields['milestones']);
        $this->put('/admin/loyalty/configuration', $fields)->assertSessionHasNoErrors();
        $this->assertSame(0, LoyaltyProgram::firstOrFail()->milestones()->count());
    }

    public function test_new_scheme_preserves_existing_card_and_earned_reward(): void
    {
        [$program, $reward] = $this->visitedProgram();
        $this->put('/admin/loyalty/configuration', $this->fields(['visits_required' => 8, 'milestones' => [['position' => 8, 'description' => 'Premio nuevo']]]))->assertSessionHasNoErrors();
        $this->assertSame(2, $program->fresh()->scheme_version);
        $this->assertSame([8], $program->milestones()->pluck('position')->all());
        $this->assertSame(10, $reward->card->visits_required);
        $this->assertSame(1, $reward->card->scheme_version);
        $this->assertSame([5, 10], array_column($reward->card->scheme_snapshot['milestones'], 'position'));
        $this->assertSame('50% de descuento', $reward->fresh()->description_snapshot);
        $this->get('/admin/loyalty/configuration')->assertOk()->assertSee('Crear nuevo esquema')->assertSee('Esquema vigente 2')->assertDontSee('están bloqueadas');
        $this->get('/admin/loyalty/customers/'.$reward->card->loyalty_customer_id)->assertOk()->assertSee('5 / 10')->assertSee('Servicio gratuito')->assertSee('Esquema 1');
    }

    public function test_positions_can_be_replaced_before_any_visit(): void
    {
        $program = $this->program($this->a);
        $this->put('/admin/loyalty/configuration', $this->fields(['visits_required' => 8, 'milestones' => [['position' => 8, 'description' => 'Premio']]]))->assertSessionHasNoErrors();
        $this->assertSame([8], $program->milestones()->pluck('position')->all());
    }

    public function test_consumers_are_searched_and_selected_only_within_active_organization(): void
    {
        $own = LoyaltyCustomer::create(['organization_id' => $this->a->id, 'name' => 'Ana Local', 'phone_normalized' => '3312345678']);
        $foreign = LoyaltyCustomer::create(['organization_id' => $this->b->id, 'name' => 'Ana Ajena', 'phone_normalized' => '3312345678']);
        $this->get('/admin/loyalty?q=ANA')->assertOk()->assertSee('Ana Local')->assertDontSee('Ana Ajena');
        $this->get('/admin/loyalty?q='.urlencode('+52 33 1234 5678'))->assertOk()->assertSee('Ana Local')->assertDontSee('Ana Ajena');
        $this->get('/admin/loyalty?q=33123')->assertOk()->assertSee('Ana Local');
        $this->get('/admin/loyalty?q=nadie')->assertOk()->assertDontSee('Ana Local')->assertSee('No encontramos clientes');
        $this->get('/admin/loyalty/customers/'.$own->id)->assertOk()->assertSee('Ana Local');
        $this->get('/admin/loyalty/customers/'.$foreign->id)->assertNotFound();
        $this->get('/admin/loyalty?organization_id='.$this->b->id)->assertForbidden();
        $this->put('/admin/loyalty/configuration', $this->fields(['organization_id' => $this->b->id]))->assertForbidden();
        $this->post('/admin/loyalty/customers', ['organization_id' => $this->b->id, 'name' => 'Otra', 'phone' => '3399999999'])->assertForbidden();
        $this->assertSame(0, LoyaltyCard::count());
    }

    public function test_registration_normalizes_phone_and_offers_existing_customer_on_duplicate(): void
    {
        $this->post('/admin/loyalty/customers', ['name' => 'Ana', 'phone' => '+52 33 1234 5678'])->assertRedirect()->assertSessionHasNoErrors();
        $own = LoyaltyCustomer::where('organization_id', $this->a->id)->firstOrFail();
        $this->assertSame('3312345678', $own->phone_normalized);
        $this->post('/admin/loyalty/customers', ['name' => 'Otro nombre', 'phone' => '3312345678'])->assertRedirect()->assertSessionHas('warning');
        $this->assertSame(1, LoyaltyCustomer::count());
        $this->assertSame('Ana', $own->fresh()->name);
        $this->get('/admin/loyalty?q=3312345678')->assertOk()->assertSee('Abrir tarjeta de');
        $this->assertSame(0, LoyaltyCard::count());
    }

    public function test_identical_phone_in_another_business_does_not_block_registration_or_leak_identity(): void
    {
        LoyaltyCustomer::create(['organization_id' => $this->b->id, 'name' => 'Identidad secreta', 'phone_normalized' => '3312345678']);
        $this->post('/admin/loyalty/customers', ['name' => 'Cliente propio', 'phone' => '3312345678'])->assertRedirect()->assertSessionHas('status')->assertSessionMissing('warning');
        $this->assertSame(2, LoyaltyCustomer::count());
        $this->get('/admin/loyalty?q=3312345678')->assertOk()->assertSee('Cliente propio')->assertDontSee('Identidad secreta');
    }

    public function test_invalid_customer_and_search_are_rejected(): void
    {
        $this->post('/admin/loyalty/customers', ['name' => '', 'phone' => '123'])->assertSessionHasErrors(['name', 'phone']);
        $this->get('/admin/loyalty?q[]=bad')->assertSessionHasErrors('q');
        $this->assertSame(0, LoyaltyCustomer::count());
    }

    public function test_reader_and_editor_permissions_are_enforced_on_server(): void
    {
        $this->a->users()->updateExistingPivot($this->user->id, ['role' => 'organization_viewer']);
        $this->get('/admin/loyalty')->assertOk()->assertDontSee('Registrar y abrir tarjeta');
        $this->post('/admin/loyalty/customers', [])->assertForbidden();
        $this->get('/admin/loyalty/configuration')->assertForbidden();
        $this->put('/admin/loyalty/configuration', [])->assertForbidden();
        $this->a->users()->updateExistingPivot($this->user->id, ['role' => 'organization_editor']);
        $this->get('/admin/loyalty/configuration')->assertForbidden();
        $this->put('/admin/loyalty/configuration', [])->assertForbidden();
        $this->post('/admin/loyalty/customers', ['name' => 'Ana', 'phone' => '3312345678'])->assertRedirect()->assertSessionHasNoErrors();
    }

    public function test_expired_and_uncontracted_organizations_cannot_write(): void
    {
        $subscription = $this->a->currentSubscription()->firstOrFail();
        $subscription->update(['status' => 'expired']);
        $this->post('/admin/loyalty/customers', [])->assertForbidden();
        $this->put('/admin/loyalty/configuration', [])->assertForbidden();
        $subscription->solutions()->delete();
        $this->get('/admin/loyalty')->assertForbidden();
    }

    public function test_phone_autocomplete_is_tenant_scoped_and_recovers_inactive_duplicates(): void
    {
        $own = LoyaltyCustomer::create(['organization_id' => $this->a->id, 'name' => 'Ana Local', 'phone_normalized' => '3312345678', 'is_active' => false]);
        LoyaltyCustomer::create(['organization_id' => $this->b->id, 'name' => 'Identidad ajena', 'phone_normalized' => '3312345678']);
        $this->getJson('/admin/loyalty/customers/suggestions?q='.urlencode('+52 33 1234 5678'))->assertOk()->assertJsonCount(1, 'customers')->assertJsonPath('customers.0.name', 'Ana Local')->assertJsonPath('customers.0.is_active', false)->assertJsonPath('can_create', false)->assertDontSee('Identidad ajena');
        $this->getJson('/admin/loyalty/customers/suggestions?q=3312345679')->assertOk()->assertJsonPath('can_create', true)->assertJsonCount(0, 'customers');
        $this->getJson('/admin/loyalty/customers/suggestions?q=33123')->assertOk()->assertJsonPath('can_create', false)->assertJsonCount(1, 'customers');
        $this->getJson('/admin/loyalty/customers/suggestions?q[]=bad')->assertUnprocessable();
        $this->getJson('/admin/loyalty/customers/suggestions?organization_id='.$this->b->id.'&q=33123')->assertForbidden();
        $this->post('/admin/loyalty/customers', ['name' => 'Duplicado', 'phone' => '+52 33 1234 5678'])->assertRedirect(route('admin.loyalty.customers.show', [$own, 'organization_id' => $this->a->id]))->assertSessionHas('warning');
        $this->assertFalse($own->fresh()->is_active);
        $this->get('/admin/loyalty/customers/'.$own->id)->assertOk()->assertSee('Reactivar cliente')->assertSee('loyalty-state-confirmation');
    }

    public function test_daily_controls_are_compact_and_state_action_lives_in_detail(): void
    {
        $this->program($this->a);
        $customer = LoyaltyCustomer::create(['organization_id' => $this->a->id, 'name' => 'Ana', 'phone_normalized' => '3312345678']);
        $response = $this->get('/admin/loyalty')->assertOk()->assertSee('loyalty-capacity-donut')->assertSee('Teléfono del cliente')->assertSee('Abrir tarjeta de Ana')->assertDontSee('Mejorar plan')->assertDontSee('Desactivar cliente')->assertDontSee('type="checkbox"', false);
        $this->assertMatchesRegularExpression('/<details[^>]*id="loyalty-registration"[^>]*hidden/', $response->getContent());
        $new = $this->get('/admin/loyalty?q=3312345679')->assertOk()->assertSee('value="3312345679"', false);
        $this->assertDoesNotMatchRegularExpression('/<details[^>]*id="loyalty-registration"[^>]*hidden/', $new->getContent());
        $this->get('/admin/loyalty/customers/'.$customer->id)->assertOk()->assertSee('Desactivar cliente')->assertSee('loyalty-state-confirmation')->assertSee('name="confirmed" value="1"', false)->assertDontSee('type="checkbox"', false);
        $this->get('/admin/loyalty/configuration')->assertOk()->assertDontSee('name="plan_id"', false)->assertSee('name="color_preset"', false)->assertSee('Mejorar plan');
        $this->post('/admin/loyalty/customers/state', ['customer_ids' => [$customer->id], 'is_active' => 0, 'confirmed' => 1])->assertSessionHasNoErrors();
        $this->assertFalse($customer->fresh()->is_active);
    }

    public function test_visual_screens_render_with_isolated_fixtures(): void
    {
        $this->program($this->a);
        LoyaltyCustomer::create(['organization_id' => $this->a->id, 'name' => 'Ana Martínez', 'phone_normalized' => '3312345678']);
        $configuration = $this->get('/admin/loyalty/configuration')->assertOk()->assertSee('loyalty.js')->assertSee('50% de descuento');
        $operation = $this->get('/admin/loyalty')->assertOk()->assertSee('Ana Martínez')->assertSee('Abrir tarjeta de');
        $customer = LoyaltyCustomer::firstOrFail();
        $detail = $this->get('/admin/loyalty/customers/'.$customer->id)->assertOk();
        $newPhone = $this->get('/admin/loyalty?q=3312345679')->assertOk();
        if ($directory = getenv('LOYALTY_PREVIEW_DIRECTORY')) {
            foreach (['configuration' => $configuration, 'phone-clients' => $operation, 'customer' => $detail, 'new-phone' => $newPhone] as $name => $response) {
                $html = VisualPageExporter::render($response->getContent(), ['/admin/loyalty/customers/'.$customer->id.'?organization_id='.$this->a->id => 'customer']);
                $html = str_replace('/assets/', 'http://localhost/acerca/site/public/assets/', $html);
                $html = str_replace('FIXTURE VISUAL AISLADO · 28/09/2026 · Datos ficticios · Acciones de escritura deshabilitadas. ', 'Vista de prueba · Datos ficticios · No guarda cambios. ', $html);
                $dom = new \DOMDocument;
                @$dom->loadHTML('<?xml encoding="UTF-8">'.$html);
                $xpath = new \DOMXPath($dom);
                foreach ($xpath->query('//button[@id="loyalty-add-reward"]|//button[@data-remove-reward]') as $button) {
                    $button->removeAttribute('disabled');
                }
                if ($name === 'configuration') {
                    $color = $dom->createElement('input');
                    $color->setAttribute('type', 'hidden'); $color->setAttribute('name', 'primary_color'); $color->setAttribute('value', '#7C3AED');
                    $dom->getElementById('loyalty-program-form')->appendChild($color);
                }
                if ($searchForm = $dom->getElementById('loyalty-customer-search')) $searchForm->setAttribute('data-suggestions-url', '/suggestions.php');
                $body = $dom->getElementsByTagName('body')->item(0);
                foreach (['admin.js', 'loyalty.js'] as $script) {
                    $node = $dom->createElement('script');
                    $node->setAttribute('src', 'http://localhost/acerca/site/public/assets/admin/'.$script);
                    $node->setAttribute('defer', 'defer');
                    $body->appendChild($node);
                }
                file_put_contents($directory.'/'.$name.'.html', $dom->saveHTML());
            }
        }
    }

    public function test_internal_admin_must_select_one_business_before_accessing_consumers(): void
    {
        $customer = LoyaltyCustomer::create(['organization_id' => $this->b->id, 'name' => 'Solo B', 'phone_normalized' => '3312345678']);
        $this->actingAs(User::factory()->superAdmin()->create());
        $this->get('/admin/loyalty')->assertOk()->assertSee('Selecciona un negocio')->assertDontSee('Solo B');
        $this->get('/admin/loyalty?organization_id='.$this->a->id)->assertOk()->assertDontSee('Solo B');
        $this->get('/admin/loyalty/customers/'.$customer->id.'?organization_id='.$this->a->id)->assertNotFound();
        $this->get('/admin/loyalty?organization_id='.$this->b->id)->assertOk()->assertSee('Solo B');
        $this->get('/admin/loyalty/configuration?organization_id='.$this->b->id)->assertOk();
    }

    public function test_compact_navigation_search_and_business_selection_keep_accessible_labels_and_permissions(): void
    {
        $this->program($this->a);
        $response = $this->get('/admin/loyalty')->assertOk()->assertSee('aria-label="Clientes"', false)->assertSee('aria-label="Configuración"', false)
            ->assertSee('aria-current="page"', false)->assertSee('aria-label="Buscar clientes"', false)->assertSee('enterkeyhint="search"', false);
        $this->get('/admin/loyalty/configuration')->assertOk()->assertSee('aria-label="Configuración" title="Configuración"', false);
        $this->a->users()->updateExistingPivot($this->user->id, ['role' => 'organization_editor']);
        $this->get('/admin/loyalty')->assertOk()->assertDontSee('aria-label="Configuración" title="Configuración"', false);
        $this->actingAs(User::factory()->superAdmin()->create());
        $selection = $this->get('/admin/loyalty')->assertOk()->assertSee('aria-label="Seleccionar negocio"', false);
        $this->get('/admin/loyalty?organization_id='.$this->a->id)->assertOk()->assertSee($this->a->name);
        if ($directory = getenv('LOYALTY_PREVIEW_DIRECTORY')) {
            foreach (['compact-customers' => $response, 'compact-business' => $selection] as $name => $page) {
                $html = VisualPageExporter::render($page->getContent(), []);
                $html = str_replace('/assets/', 'http://localhost/acerca/site/public/assets/', $html);
                file_put_contents($directory.'/'.$name.'.html', $html);
            }
        }
    }

    public function test_program_actions_are_grouped_and_customer_management_stays_in_customer_context(): void
    {
        $program = $this->program($this->a);
        $customer = LoyaltyCustomer::create(['organization_id' => $this->a->id, 'name' => 'Consumidor ficticio UX', 'phone_normalized' => '0000000097']);
        $configuration = $this->get('/admin/loyalty/configuration')->assertOk()
            ->assertSee('Configuración del programa')->assertSee('Capacidad contratada')->assertDontSee('Desactivar cliente');
        $detail = $this->get('/admin/loyalty/customers/'.$customer->id)->assertOk()
            ->assertSee('<summary>Administrar cliente</summary>', false)->assertSee('Desactivar cliente')->assertSee('loyalty-state-confirmation');
        if ($directory = getenv('LOYALTY_PREVIEW_DIRECTORY')) {
            foreach (['program-actions' => $configuration, 'customer-management' => $detail] as $name => $response) {
                $html = VisualPageExporter::render($response->getContent(), []);
                file_put_contents($directory.'/'.$name.'.html', str_replace('/assets/', 'http://localhost/acerca/site/public/assets/', $html));
            }
        }
        $this->a->users()->updateExistingPivot($this->user->id, ['role' => 'organization_viewer']);
        $this->get('/admin/loyalty/customers/'.$customer->id)->assertOk()->assertDontSee('<summary>Administrar cliente</summary>', false);
    }
}
