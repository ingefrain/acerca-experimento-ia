<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\OnboardingProgressService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesSaas;
use Tests\TestCase;

class ClientSetupWizardTest extends TestCase
{
    use CreatesSaas, RefreshDatabase;

    private function internal(): void
    {
        $this->actingAs(User::factory()->superAdmin()->create());
    }

    private function business(): void
    {
        $this->a->update(['contact_name' => 'Ana', 'phone' => '5512345678', 'email' => 'business@example.test', 'address' => 'Calle de prueba 10']);
    }

    private function progress(): array
    {
        return app(OnboardingProgressService::class)->forOrganization($this->a->fresh());
    }

    public function test_new_client_is_in_setup_and_progress_only_counts_selected_modules(): void
    {
        $this->internal();
        $this->get('/admin/clients')->assertViewHas('organizations', fn ($rows) => $rows->firstWhere('id', $this->a->id)->operations['health'] === 'setup');
        $this->business();
        $this->contractSolutions(['reviews']);
        $progress = $this->progress();
        $this->assertTrue($progress['steps']['business']['done']);
        $this->assertTrue($progress['steps']['plan']['done']);
        $this->assertTrue($progress['steps']['access']['done']);
        $this->assertSame(['reviews'], array_keys($progress['configuration']));
        $this->assertTrue($progress['steps']['configuration']['done']);
        $this->assertLessThan(100, $progress['percent']);
        $this->a->menus()->delete();
        $this->a->microsites()->delete();
        $this->assertSame($progress['percent'], $this->progress()['percent']);
    }

    public function test_finish_requires_actual_resources_and_manual_checks(): void
    {
        $this->internal();
        $this->business();
        $this->contractSolutions(['reviews']);
        $this->post(route('admin.clients.setup.complete', $this->a))->assertSessionHasErrors('setup');
        $this->assertNull($this->a->fresh()->setup_completed_at);
        $this->put(route('admin.clients.setup.verify', $this->a), ['checks' => ['login', 'reviews_link', 'reviews_qr', 'reviews_nfc']])->assertSessionHasNoErrors();
        $this->assertSame(100, $this->progress()['percent']);
        $this->post(route('admin.clients.setup.complete', $this->a))->assertSessionHasNoErrors();
        $when = $this->a->fresh()->setup_completed_at;
        $this->assertNotNull($when);
        $this->assertSame(auth()->id(), $this->a->fresh()->setup_verifications['login']['verified_by']);
        $this->travel(1)->minutes();
        $this->post(route('admin.clients.setup.complete', $this->a))->assertSessionHasNoErrors();
        $this->assertTrue($when->equalTo($this->a->fresh()->setup_completed_at));
        $this->get('/admin/clients')->assertViewHas('organizations', fn ($rows) => $rows->firstWhere('id', $this->a->id)->operations['health'] === 'healthy');
        $this->get(route('admin.organizations.show', $this->a))->assertOk()->assertSee('Revisar configuración del cliente');
        $this->ra['smart-links']->update(['is_active' => false]);
        $this->get('/admin/clients')->assertViewHas('organizations', fn ($rows) => $rows->firstWhere('id', $this->a->id)->operations['health'] === 'attention');
    }

    public function test_invited_user_is_pending_and_inactive_plan_blocks_completion(): void
    {
        $this->assertTrue($this->progress()['steps']['access']['done']);
        $this->client->forceFill(['activation_pending' => true])->save();
        $this->assertFalse($this->progress()['steps']['access']['done']);
        $this->a->currentSubscription->update(['status' => 'expired']);
        $this->assertFalse($this->progress()['steps']['plan']['done']);
        $this->assertTrue($this->progress()['steps']['plan']['warning']);
        $this->a->currentSubscription->update(['status' => 'active']);
        $this->a->update(['is_active' => false]);
        $this->assertFalse($this->progress()['steps']['plan']['done']);
    }

    public function test_menu_configuration_requires_active_categories_and_products(): void
    {
        $this->contractSolutions(['menu']);
        $this->assertFalse($this->progress()['steps']['configuration']['done']);
        $category = $this->ra['menus']->categories()->create(['name' => 'Café']);
        $item = $category->items()->create(['name' => 'Espresso', 'price' => 40]);
        $this->assertTrue($this->progress()['steps']['configuration']['done']);
        $item->update(['is_active' => false]);
        $this->assertFalse($this->progress()['steps']['configuration']['done']);
    }

    public function test_microsite_and_agenda_require_connected_resources(): void
    {
        $this->contractSolutions(['microsite', 'appointments']);
        $this->assertFalse($this->progress()['steps']['configuration']['done']);
        $this->ra['microsites']->update(['primary_color' => '#7A3CFF']);
        $this->ra['microsites']->links()->create(['label' => 'Página', 'type' => 'url', 'url' => 'https://example.test']);
        $this->ra['staff']->workingHours()->create(['organization_id' => $this->a->id, 'day_of_week' => 1, 'start_time' => '09:00', 'end_time' => '17:00']);
        $this->assertTrue($this->progress()['steps']['configuration']['done']);
        $this->ra['staff']->services()->detach();
        $this->assertFalse($this->progress()['steps']['configuration']['done']);
    }

    public function test_welcome_shows_only_services_in_the_current_contract_and_agenda_actions(): void
    {
        $this->contractSolutions(['appointments']);
        $this->actingAs($this->client);

        $response = $this->get(route('admin.welcome.show'))->assertOk()
            ->assertSee('Completa la configuración de tu negocio')
            ->assertSee('Agenda')
            ->assertSee('Servicios para ofrecer')
            ->assertSee('Horarios de atención')
            ->assertSee('Configurar horarios')
            ->assertSee(route('admin.appointments.setup'))
            ->assertDontSee('Smart Links')
            ->assertDontSee('Fidelización')
            ->assertDontSee('Menú digital')
            ->assertDontSee('SECRETO INTERNO');

        $this->assertSame(['appointments'], array_column($response->viewData('readiness')['services'], 'slug'));
        $this->assertSame('pending', $response->viewData('readiness')['services'][0]['state']);
    }

    public function test_welcome_marks_agenda_ready_from_the_existing_availability_rules(): void
    {
        $this->contractSolutions(['appointments']);
        \App\Models\WorkingHour::create(['organization_id' => $this->a->id, 'staff_member_id' => $this->ra['staff']->id,
            'day_of_week' => 1, 'start_time' => '08:00', 'end_time' => '18:00', 'is_active' => true]);
        $this->actingAs($this->client);

        $response = $this->get(route('admin.welcome.show'))->assertOk()->assertSee('La configuración está completa y este servicio está listo para usarse.');
        $this->assertTrue($response->viewData('readiness')['all_ready']);
        $this->assertSame(100, $response->viewData('readiness')['percent']);
    }

    public function test_welcome_marks_contract_or_platform_blocks_for_acerca_without_showing_internal_billing_details(): void
    {
        $this->contractSolutions(['appointments']);
        $this->a->currentSubscription->update(['status' => 'expired']);
        $this->actingAs($this->client);

        $response = $this->get(route('admin.welcome.show'))->assertOk()
            ->assertSee('Requiere atención de ACERCA')
            ->assertSee('El equipo ACERCA debe revisar un requisito')
            ->assertDontSee('SECRETO INTERNO')
            ->assertDontSee('Cobranza');

        $this->assertSame('attention', $response->viewData('readiness')['services'][0]['state']);
        $this->assertNull($response->viewData('readiness')['percent']);
    }

    public function test_welcome_does_not_offer_configuration_actions_to_a_viewer(): void
    {
        $this->contractSolutions(['appointments']);
        $this->role('organization_viewer');
        $this->actingAs($this->client);

        $this->get(route('admin.welcome.show'))->assertOk()
            ->assertSee('Pide a la persona administradora del negocio que complete estos pasos.')
            ->assertDontSee('Configurar horarios');
    }

    public function test_welcome_does_not_show_a_fake_progress_when_services_are_not_confirmed(): void
    {
        $this->actingAs($this->client);

        $response = $this->get(route('admin.welcome.show'))->assertOk()
            ->assertSee('Servicios por confirmar')
            ->assertSee('El equipo ACERCA debe confirmar qué servicios están disponibles')
            ->assertDontSee('% configurado');

        $this->assertSame([], $response->viewData('readiness')['services']);
        $this->assertNull($response->viewData('readiness')['percent']);
    }

    public function test_tabs_are_protected_and_preserve_tenant_isolation(): void
    {
        $this->internal();
        foreach (['summary', 'access', 'subscription', 'billing', 'followup', 'history', 'privacy'] as $section) {
            $this->get(route('admin.organizations.show', [$this->a, 'section' => $section]))->assertOk()->assertViewHas('section', $section)->assertDontSee('BBB');
        }
        $this->get(route('admin.organizations.show', [$this->a, 'section' => 'unknown']))->assertNotFound();
        $this->actingAs($this->client);
        foreach (['organization_admin', 'organization_editor', 'organization_viewer'] as $role) {
            $this->role($role);
            $this->get(route('admin.organizations.show', $this->a))->assertOk()->assertDontSee('Notas internas')->assertDontSee('Crear cargo');
            $this->get(route('admin.organizations.show', [$this->a, 'section' => 'billing']))->assertForbidden();
            $this->get(route('admin.organizations.show', [$this->b, 'section' => 'privacy']))->assertNotFound();
            $this->post(route('admin.clients.setup.complete', $this->a))->assertForbidden();
        }
    }

    public function test_setup_state_cannot_be_mass_assigned_through_business_form(): void
    {
        $this->actingAs($this->client);
        $this->put(route('admin.my-business.update'), ['name' => 'Nuevo nombre',
            'setup_completed_at' => now()->toIso8601String()]);
        $this->assertNull($this->a->fresh()->setup_completed_at);

    }
}
