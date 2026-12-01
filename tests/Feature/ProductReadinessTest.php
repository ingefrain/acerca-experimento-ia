<?php

namespace Tests\Feature;

use App\Models\AccountActivation;
use App\Models\AnalyticsEvent;
use App\Models\Charge;
use App\Models\Menu;
use App\Models\Organization;
use App\Models\Payment;
use App\Models\User;
use App\Services\OnboardingProgressService;
use Database\Seeders\ClientOnboardingDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreatesSaas;
use Tests\TestCase;

class ProductReadinessTest extends TestCase
{
    use CreatesSaas, RefreshDatabase;

    public function test_checklist_infers_progress_and_dashboard_only_shows_own_attention_items(): void
    {
        $empty = Organization::create(['name' => 'Vacío', 'slug' => 'vacio']);
        $this->assertSame(10, app(OnboardingProgressService::class)->forOrganization($empty)['percent']);
        $this->assertSame(30, app(OnboardingProgressService::class)->forOrganization($this->a)['percent']);
        AnalyticsEvent::create(['organization_id' => $this->a->id, 'smart_link_id' => $this->ra['smart-links']->id, 'source' => 'nfc']);
        AnalyticsEvent::create(['organization_id' => $this->b->id, 'smart_link_id' => $this->rb['smart-links']->id, 'source' => 'qr']);
        $this->contractSolutions(['appointments', 'smart-links', 'leads']);
        $this->actingAs($this->client);
        $this->get('/admin/dashboard')->assertOk()->assertSee('AAA')->assertDontSee('BBB')->assertSee('Puesta en marcha')->assertSee('Ver qué falta')
            ->assertViewHas('smartLinkCount', 1)
            ->assertViewHas('agenda', fn ($agenda) => $agenda['upcoming']->count() === 1 && $agenda['upcoming']->first()->organization_id === $this->a->id)
            ->assertViewHas('recentLeads', fn ($items) => $items->count() === 1 && $items->first()->organization_id === $this->a->id);
        $this->role('organization_viewer');
        $this->get('/admin/dashboard')->assertOk()->assertDontSee('+ Crear')->assertSee('Ver agenda');
    }

    public function test_my_business_has_a_server_selected_tenant_and_rejects_sensitive_fields(): void
    {
        $this->actingAs($this->client);
        $fields = ['name' => 'Mi negocio', 'email' => 'mi@example.test'];
        $this->get('/admin/my-business')->assertOk()->assertSee('Negocio A')->assertDontSee('Negocio B');
        $this->put('/admin/my-business', $fields)->assertSessionHasNoErrors();
        $this->put('/admin/my-business', $fields + ['slug' => 'slug-manipulado'])->assertSessionHasErrors('slug');
        $this->assertSame('negocio-a', $this->a->fresh()->slug);
        foreach (['organization_id' => $this->b->id, 'plan_id' => $this->plan->id, 'amount' => '0.01', 'status' => 'active', 'is_active' => 1, 'balance' => 0, 'source' => 'internal', 'role' => 'super_admin'] as $key => $value) {
            $response = $this->put('/admin/my-business', $fields + [$key => $value]);
            if ($key === 'organization_id') {
                $response->assertForbidden();
            } else {
                $response->assertSessionHasErrors($key);
            }
        }
        $this->assertSame('Negocio B', $this->b->fresh()->name);
        $this->role('organization_editor');
        $this->get('/admin/my-business')->assertOk()->assertDontSee('Guardar datos');
        $this->put('/admin/my-business', $fields)->assertForbidden();
    }

    public function test_my_plan_discloses_only_own_balance_and_no_commercial_mutations(): void
    {
        $charge = $this->a->charges()->create(['amount' => '123.45', 'due_date' => '2026-10-06', 'concept' => 'PRIVADO']);
        $this->b->charges()->create(['amount' => '900.00', 'due_date' => '2026-10-06', 'concept' => 'AJENO']);
        $this->actingAs($this->client);
        $this->get('/admin/my-subscription')->assertOk()->assertSee('$123.45 MXN')->assertSee('Inicio del contrato')->assertSee('Cargos')->assertSee('PRIVADO')->assertDontSee('SECRETO INTERNO')->assertDontSee('AJENO');
        $this->post(route('admin.payments.store', $charge), ['amount' => '123.45'])->assertForbidden();
        $this->post(route('admin.subscriptions.store', $this->a), ['plan_id' => $this->plan->id])->assertForbidden();
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_multi_menu_index_uses_cards_without_queries_per_row(): void
    {
        $this->contractSolutions(['menu']);
        $this->actingAs($this->client);
        $category = $this->ra['menus']->categories()->create(['name' => 'Uno']);
        $category->items()->create(['name' => 'Producto']);
        foreach (range(1, 5) as $i) {
            Menu::create(['organization_id' => $this->a->id, 'name' => 'Menu '.$i, 'slug' => 'menu-'.$i]);
        }
        DB::enableQueryLog();
        $this->get('/admin/menus')->assertOk()->assertViewHas('menus', fn ($menus) => $menus->count() === 6)
            ->assertSee('menu-list-cards', false)->assertDontSee('<table', false);
        $first = count(DB::getQueryLog());
        DB::flushQueryLog();
        foreach (range(6, 10) as $i) {
            Menu::create(['organization_id' => $this->a->id, 'name' => 'Menu '.$i, 'slug' => 'menu-'.$i]);
        }
        DB::flushQueryLog();
        $this->get('/admin/menus')->assertOk()->assertViewHas('menus', fn ($menus) => $menus->count() === 11);
        $this->assertSame($first, count(DB::getQueryLog()));
        DB::disableQueryLog();
    }

    public function test_onboarding_demo_is_repeatable_without_rotating_tokens_passwords_or_payments(): void
    {
        User::factory()->superAdmin()->create();
        $this->seed(ClientOnboardingDemoSeeder::class);
        $passwords = User::orderBy('id')->pluck('password', 'id')->all();
        $counts = [User::count(), AccountActivation::count(), Payment::count(), Charge::count()];
        $tokenHash = AccountActivation::firstOrFail()->token_hash;
        $this->seed(ClientOnboardingDemoSeeder::class);
        $this->assertSame($passwords, User::orderBy('id')->pluck('password', 'id')->all());
        $this->assertSame($counts, [User::count(), AccountActivation::count(), Payment::count(), Charge::count()]);
        $this->assertSame($tokenHash, AccountActivation::firstOrFail()->token_hash);
        $this->assertTrue(User::where('email', 'activacion@example.test')->firstOrFail()->activation_pending);
    }
}
