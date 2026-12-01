<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use App\Services\AgendaSetupService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesSaas;
use Tests\TestCase;

class AgendaSetupTest extends TestCase
{
    use CreatesSaas, RefreshDatabase;

    private function internal(): void
    {
        $this->actingAs(User::factory()->superAdmin()->create());
    }

    public function test_structural_progress_explains_each_missing_requirement_and_accepts_a_valid_combination(): void
    {
        $organization = Organization::create(['name' => 'Agenda nueva', 'slug' => 'agenda-nueva']);
        $status = fn () => app(AgendaSetupService::class)->status($organization->fresh());

        $this->assertFalse($status()['steps']['service']['done']);
        $service = $organization->services()->create(['name' => 'Consulta', 'duration_minutes' => 60]);
        $this->assertFalse($status()['steps']['staff']['done']);
        $staff = $organization->staffMembers()->create(['name' => 'María González']);
        $this->assertFalse($status()['steps']['assignment']['done']);
        $staff->services()->attach($service);
        $this->assertFalse($status()['steps']['hours']['done']);
        $this->assertSame('Falta configurar horarios para María González.', $status()['steps']['hours']['message']);

        $hour = $staff->workingHours()->create(['organization_id' => $organization->id, 'day_of_week' => 1,
            'start_time' => '09:00', 'end_time' => '09:30', 'is_active' => true]);
        $this->assertTrue($status()['steps']['hours']['done']);
        $this->assertFalse($status()['ready']);
        $this->assertSame('Los horarios existentes no permiten atender la duración del servicio.', $status()['steps']['verification']['message']);

        $hour->update(['end_time' => '10:00']);
        $this->assertTrue($status()['ready']);
        $this->assertSame('Agenda lista para recibir reservas.', $status()['steps']['verification']['message']);

        $center = $organization->branches()->create(['name' => 'Centro', 'slug' => 'centro']);
        $north = $organization->branches()->create(['name' => 'Norte', 'slug' => 'norte']);
        $service->update(['branch_id' => $center->id]);
        $staff->update(['branch_id' => $center->id]);
        $hour->update(['branch_id' => $north->id]);
        $this->assertFalse($status()['ready']);
        $this->assertSame('El servicio, el profesional y sus horarios no coinciden en una sucursal compatible.', $status()['steps']['verification']['message']);
    }

    public function test_super_admin_filter_is_preserved_in_list_create_and_pagination(): void
    {
        $this->internal();
        foreach (range(1, 21) as $number) {
            $this->a->staffMembers()->create(['name' => 'A '.$number]);
        }

        $response = $this->get(route('admin.staff.index', ['organization_id' => $this->a->id]));
        $response->assertOk()->assertSee('A 1')->assertDontSee('BBB')
            ->assertViewHas('organization', fn ($organization) => $organization->is($this->a))
            ->assertSee('organization_id='.$this->a->id, false);
        $this->get(route('admin.staff.create', ['organization_id' => $this->a->id]))
            ->assertOk()->assertViewHas('record', fn ($record) => (int) $record->organization_id === $this->a->id);
        $this->get(route('admin.appointments.setup', ['organization_id' => $this->a->id]))
            ->assertOk()->assertSee('Negocio A')->assertDontSee('Negocio B ·');
    }

    public function test_organization_admin_cannot_switch_tenant_with_query_parameter(): void
    {
        $this->contractSolutions(['appointments']);
        $this->actingAs($this->client);
        $this->get(route('admin.staff.index'))->assertOk()->assertSee('AAA')->assertDontSee('BBB');
        $this->get(route('admin.staff.index', ['organization_id' => $this->b->id]))->assertForbidden();
        $this->get(route('admin.appointments.setup', ['organization_id' => $this->b->id]))->assertForbidden();
    }

    public function test_wizard_exposes_schedule_action_and_valid_configuration_reaches_public_slots(): void
    {
        $this->internal();
        $organization = Organization::create(['name' => 'Flujo Agenda', 'slug' => 'flujo-agenda']);
        $organization->subscriptions()->create(['plan_id' => $this->plan->id, 'status' => 'active', 'starts_at' => now(), 'amount' => 349, 'currency' => 'MXN', 'billing_interval' => 'monthly']);
        $this->contractSolutions(['appointments'], $organization);
        $organization->currentSubscription()->first()->solutions()->first()->update(['limits' => ['staff_count' => 3]]);
        $branch = $organization->branches()->create(['name' => 'Centro', 'slug' => 'centro']);
        $this->post(route('admin.services.store'), ['organization_id' => $organization->id, 'branch_id' => $branch->id,
            'name' => 'Consulta', 'duration_minutes' => 30, 'is_active' => 1])->assertSessionHasNoErrors();
        $service = $organization->services()->firstOrFail();
        $this->post(route('admin.staff.store'), ['organization_id' => $organization->id, 'branch_id' => $branch->id,
            'name' => 'María', 'is_active' => 1, 'assigned_ids' => [$service->id]])->assertSessionHasNoErrors();
        $staff = $organization->staffMembers()->firstOrFail();
        $this->post(route('admin.staff.hours.store', $staff), ['branch_id' => $branch->id, 'day_of_week' => 1,
            'start_time' => '09:00', 'end_time' => '10:00', 'is_active' => 1])->assertSessionHasNoErrors();

        $this->get(route('admin.staff.index', ['organization_id' => $organization->id]))
            ->assertOk()->assertSee('Horarios y bloqueos')
            ->assertSee(route('admin.staff.show', [$staff, 'organization_id' => $organization->id]).'#staff-hours', false);
        $this->get(route('admin.appointments.setup', ['organization_id' => $organization->id]))
            ->assertOk()->assertSee('Configuración completa')->assertSee('Probar agenda pública');

        $selection = ['branch_id' => $branch->id, 'service_id' => $service->id, 'staff_member_id' => $staff->id, 'date' => '2026-10-05'];
        $this->get(route('booking.show', ['organizationSlug' => $organization->slug] + $selection))
            ->assertOk()->assertSee('09:00')->assertSee('09:30');
    }

    public function test_public_page_distinguishes_invalid_setup_from_a_valid_day_without_slots(): void
    {
        $this->contractSolutions(['appointments']);
        $this->get(route('booking.show', $this->a->slug))->assertOk()
            ->assertSee('La agenda de este negocio no está disponible actualmente.');
        $this->ra['staff']->workingHours()->create(['organization_id' => $this->a->id, 'day_of_week' => 1,
            'start_time' => '09:00', 'end_time' => '10:00', 'is_active' => true]);
        $selection = ['service_id' => $this->ra['services']->id, 'staff_member_id' => $this->ra['staff']->id, 'date' => '2026-10-06'];
        $this->get(route('booking.show', ['organizationSlug' => $this->a->slug] + $selection))->assertOk()
            ->assertSee('No hay horarios disponibles para esta fecha. Prueba seleccionando otro día.');
    }
}
