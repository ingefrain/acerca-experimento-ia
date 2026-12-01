<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\Service;
use App\Models\StaffMember;
use App\Models\User;
use App\Services\AppointmentBookingService;
use Carbon\CarbonImmutable;
use Database\Seeders\AgendaDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesAgenda;
use Tests\TestCase;

class AgendaAdminTest extends TestCase
{
    use CreatesAgenda, RefreshDatabase;

    private function admin(): void
    {
        $this->actingAs(User::factory()->superAdmin()->create());
    }

    private function serviceFields(array $overrides = []): array
    {
        return array_merge(['organization_id' => $this->organization->id, 'branch_id' => $this->branch->id, 'name' => 'Barba', 'duration_minutes' => 45, 'price' => '150.00', 'is_active' => 1, 'assigned_ids' => [$this->staff->id]], $overrides);
    }

    public function test_all_admin_agenda_pages_and_mutations_require_auth(): void
    {
        $appointment = $this->makeAppointment();
        foreach (['/admin/services', '/admin/services/create', '/admin/services/'.$this->service->id, '/admin/services/'.$this->service->id.'/edit', '/admin/staff', '/admin/staff/create', '/admin/staff/'.$this->staff->id, '/admin/staff/'.$this->staff->id.'/edit', '/admin/appointments', '/admin/appointments/calendar', '/admin/appointments/'.$appointment->id] as $url) {
            $this->get($url)->assertRedirect('/login');
        }
        $this->post('/admin/services', $this->serviceFields())->assertRedirect('/login');
        $this->post('/admin/staff', [])->assertRedirect('/login');
        $this->post(route('admin.staff.hours.store', $this->staff), [])->assertRedirect('/login');
        $this->post(route('admin.staff.blocks.store', $this->staff), [])->assertRedirect('/login');
        $this->patch(route('admin.appointments.status', $appointment), ['status' => 'cancelled'])->assertRedirect('/login');
    }

    public function test_service_create_edit_assignment_toggle_and_pages(): void
    {
        $this->admin();
        $this->get('/admin/services/create')->assertOk();
        $this->post('/admin/services', $this->serviceFields())->assertSessionHasNoErrors()->assertRedirect();
        $service = Service::where('name', 'Barba')->firstOrFail();
        $this->assertSame(45, $service->duration_minutes);
        $this->assertSame('150.00', $service->price);
        $this->assertTrue($service->staffMembers->contains($this->staff));
        $this->get('/admin/services')->assertOk()->assertSee('Barba');
        $this->get(route('admin.services.show', $service))->assertOk()->assertSee('Diego');
        $this->get(route('admin.services.edit', $service))->assertOk();
        $this->put(route('admin.services.update', $service), $this->serviceFields(['name' => 'Barba premium', 'duration_minutes' => 60]))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('services', ['id' => $service->id, 'name' => 'Barba premium', 'duration_minutes' => 60]);
        $this->post(route('admin.services.toggle', $service))->assertRedirect();
        $this->assertFalse($service->fresh()->is_active);
        $this->post(route('admin.services.toggle', $service))->assertRedirect();
        $this->assertTrue($service->fresh()->is_active);
    }

    public function test_service_duration_and_price_validation(): void
    {
        $this->admin();
        foreach ([0, -1, 1.5, 1441] as $duration) {
            $this->post('/admin/services', $this->serviceFields(['duration_minutes' => $duration]))->assertSessionHasErrors('duration_minutes');
        }
        $this->post('/admin/services', $this->serviceFields(['price' => -5]))->assertSessionHasErrors('price');
        $this->post('/admin/services', $this->serviceFields(['price' => 2.456]))->assertSessionHasErrors('price');
        $this->assertDatabaseCount('services', 1);
    }

    public function test_staff_create_edit_assigned_services_toggle_and_pages(): void
    {
        $this->admin();
        $plan = \App\Models\Plan::create(['slug' => 'agenda-test', 'name' => 'Agenda', 'price' => 349, 'currency' => 'MXN', 'billing_interval' => 'monthly']);
        $contract = $this->organization->subscriptions()->create(['plan_id' => $plan->id, 'status' => 'active', 'starts_at' => now(), 'amount' => 349, 'currency' => 'MXN', 'billing_interval' => 'monthly']);
        $solution = \App\Models\CommercialSolution::create(['slug' => 'appointments'] + \App\Services\CommercialCapabilities::CATALOG['appointments']);
        $contract->solutions()->create(['commercial_solution_id' => $solution->id, 'solution_name_snapshot' => $solution->name, 'limits' => ['staff_count' => 3]]);
        $contract->forceFill(['commercial_terms_confirmed_at' => now()])->save();
        $fields = ['organization_id' => $this->organization->id, 'branch_id' => $this->branch->id, 'name' => 'Carlos', 'email' => 'carlos@example.com', 'is_active' => 1, 'assigned_ids' => [$this->service->id]];
        $this->get('/admin/staff/create')->assertOk();
        $this->post('/admin/staff', $fields)->assertSessionHasNoErrors();
        $staff = StaffMember::where('name', 'Carlos')->firstOrFail();
        $this->assertTrue($staff->services->contains($this->service));
        $this->get('/admin/staff')->assertOk()->assertSee('Carlos');
        $this->get(route('admin.staff.show', $staff))->assertOk()->assertSee('Horarios semanales');
        $this->get(route('admin.staff.edit', $staff))->assertOk();
        $this->put(route('admin.staff.update', $staff), array_merge($fields, ['bio' => 'Especialista demo']))->assertSessionHasNoErrors();
        $this->assertSame('Especialista demo', $staff->fresh()->bio);
        $this->post(route('admin.staff.toggle', $staff), ['is_active' => 0])->assertRedirect();
        $this->assertFalse($staff->fresh()->is_active);
    }

    public function test_resource_assignments_and_ownership_cannot_cross_organizations_or_branches(): void
    {
        $this->admin();
        $other = Organization::create(['name' => 'Otro', 'slug' => 'otro']);
        $staff = $other->staffMembers()->create(['name' => 'Ajeno']);
        $branch = $other->branches()->create(['name' => 'Ajena', 'slug' => 'ajena']);
        $this->post('/admin/services', $this->serviceFields(['assigned_ids' => [$staff->id]]))->assertSessionHasErrors('assigned_ids.0');
        $this->post('/admin/services', $this->serviceFields(['branch_id' => $branch->id]))->assertSessionHasErrors('branch_id');
        $this->put(route('admin.services.update', $this->service), $this->serviceFields(['organization_id' => $other->id, 'branch_id' => null, 'assigned_ids' => []]))->assertSessionHasErrors('organization_id');
        $north = $this->organization->branches()->create(['name' => 'Norte', 'slug' => 'norte']);
        $this->post('/admin/services', $this->serviceFields(['branch_id' => $north->id]))->assertSessionHasErrors('assigned_ids');
        $this->put(route('admin.staff.update', $this->staff), ['organization_id' => $this->organization->id, 'branch_id' => $north->id, 'name' => 'Diego', 'is_active' => 1, 'assigned_ids' => []])->assertSessionHasErrors('branch_id');
        $this->assertSame($this->branch->id, $this->staff->fresh()->branch_id);
    }

    public function test_hours_can_be_created_edited_deactivated_deleted_with_validation(): void
    {
        $this->admin();
        $url = route('admin.staff.hours.store', $this->staff);
        $data = ['branch_id' => $this->branch->id, 'day_of_week' => 2, 'start_time' => '09:00', 'end_time' => '13:00', 'is_active' => 1];
        $this->post($url, $data)->assertSessionHasNoErrors();
        $hour = $this->staff->workingHours()->where('day_of_week', 2)->firstOrFail();
        $this->post($url, $data)->assertSessionHasErrors('start_time');
        $this->post($url, array_merge($data, ['start_time' => '10:00']))->assertSessionHasErrors('start_time');
        $this->post($url, array_merge($data, ['start_time' => '13:00']))->assertSessionHasErrors('end_time');
        $this->post($url, array_merge($data, ['day_of_week' => 8]))->assertSessionHasErrors('day_of_week');
        $this->put(route('admin.staff.hours.update', [$this->staff, $hour]), array_merge($data, ['end_time' => '14:00', 'is_active' => 0]))->assertSessionHasNoErrors();
        $this->assertFalse($hour->fresh()->is_active);
        $this->delete(route('admin.staff.hours.destroy', [$this->staff, $hour]))->assertRedirect();
        $this->assertDatabaseMissing('working_hours', ['id' => $hour->id]);
    }

    public function test_hours_cannot_orphan_upcoming_appointments_and_nested_resources_are_scoped(): void
    {
        $this->admin();
        $this->makeAppointment();
        $hour = $this->staff->workingHours()->orderBy('start_time')->first();
        $this->delete(route('admin.staff.hours.destroy', [$this->staff, $hour]))->assertSessionHasErrors('start_time');
        $this->assertDatabaseHas('working_hours', ['id' => $hour->id]);
        $this->put(route('admin.staff.hours.update', [$this->staff, $hour]), ['branch_id' => $this->branch->id, 'day_of_week' => 1, 'start_time' => '10:00', 'end_time' => '14:00', 'is_active' => 1])->assertSessionHasErrors('start_time');
        $this->assertSame('09:00:00', $hour->fresh()->start_time);
        $other = $this->organization->staffMembers()->create(['name' => 'Otra persona']);
        $this->delete(route('admin.staff.hours.destroy', [$other, $hour]))->assertNotFound();
    }

    public function test_blocks_create_remove_and_validate_conflicts_dates_and_ownership(): void
    {
        $this->admin();
        $url = route('admin.staff.blocks.store', $this->staff);
        $data = ['branch_id' => $this->branch->id, 'starts_at' => '2026-10-05T10:00', 'ends_at' => '2026-10-05T11:00', 'reason' => 'Reunión'];
        $this->post($url, $data)->assertSessionHasNoErrors();
        $block = $this->staff->scheduleBlocks()->firstOrFail();
        $this->assertSame('2026-10-05 16:00', $block->starts_at->utc()->format('Y-m-d H:i'));
        $this->assertNotContains('10:00', $this->slots());
        $this->post($url, array_merge($data, ['ends_at' => '2026-10-05T09:00']))->assertSessionHasErrors('ends_at');
        $this->makeAppointment();
        $this->post($url, array_merge($data, ['starts_at' => '2026-10-05T09:00']))->assertSessionHasErrors('starts_at');
        $other = $this->organization->staffMembers()->create(['name' => 'Otra persona']);
        $this->delete(route('admin.staff.blocks.destroy', [$other, $block]))->assertNotFound();
        $this->delete(route('admin.staff.blocks.destroy', [$this->staff, $block]))->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('schedule_blocks', ['id' => $block->id]);
        $this->assertContains('10:00', $this->slots());
    }

    public function test_appointments_list_filters_detail_calendar_and_dashboard(): void
    {
        $this->admin();
        $appointment = $this->makeAppointment(['customer_name' => 'Ana Pérez']);
        $other = $this->makeAppointment(['customer_name' => 'Otro cliente', 'status' => 'cancelled']);
        $this->get('/admin/appointments')->assertOk()->assertSee('Ana Pérez')->assertSee('Otro cliente');
        $filters = ['date' => '2026-10-05', 'status' => 'pending', 'organization_id' => $this->organization->id, 'branch_id' => $this->branch->id, 'service_id' => $this->service->id, 'staff_member_id' => $this->staff->id, 'customer' => 'ANA'];
        $this->get('/admin/appointments?'.http_build_query($filters))->assertOk()->assertViewHas('appointments', fn ($rows) => $rows->total() === 1 && $rows->first()->id === $appointment->id);
        foreach (['organization_id', 'branch_id', 'service_id', 'staff_member_id'] as $field) {
            $this->get('/admin/appointments?'.$field.'=9999')->assertOk()->assertViewHas('appointments', fn ($rows) => $rows->total() === 0);
        }
        $this->get('/admin/appointments?date=2026-10-06')->assertOk()->assertViewHas('appointments', fn ($rows) => $rows->total() === 0);
        $this->get(route('admin.appointments.show', $appointment))->assertOk()->assertSee('5598765432')->assertSee('privado@example.com')->assertSee('30 minutos');
        $this->get('/admin/appointments/calendar?week=2026-10-05')->assertOk()->assertSee('Ana Pérez')->assertSee('Lunes');
        $this->get('/admin/appointments/calendar?week=2026-10-12')->assertOk()->assertDontSee('Ana Pérez');
        $this->get('/admin/dashboard')->assertOk()->assertViewHas('counts', fn ($counts) => $counts['appointments_today'] === 2 && $counts['appointments_upcoming'] === 1);
    }

    public function test_list_defaults_to_business_today_but_accepts_explicit_or_empty_date(): void
    {
        $this->admin();
        $today=$this->makeAppointment();
        $other=$this->makeAppointment(['starts_at'=>$today->starts_at->addDay(),'ends_at'=>$today->ends_at->addDay()]);
        $this->travelTo(CarbonImmutable::parse('2026-10-06 03:00:00','UTC'));
        $this->get('/admin/appointments')->assertOk()->assertSee('value="2026-10-05"',false)
            ->assertViewHas('appointments',fn($rows)=>$rows->total()===1 && $rows->first()->id===$today->id);
        $this->get('/admin/appointments?date=2026-10-06')->assertOk()
            ->assertViewHas('appointments',fn($rows)=>$rows->total()===1 && $rows->first()->id===$other->id);
        $this->get('/admin/appointments?date=')->assertOk()
            ->assertViewHas('appointments',fn($rows)=>$rows->total()===2);
    }

    public function test_cancellation_frees_slot_and_reactivation_cannot_conflict(): void
    {
        $this->admin();
        $appointment = $this->makeAppointment();
        $url = route('admin.appointments.status', $appointment);
        $this->patch($url, ['status' => 'confirmed'])->assertSessionHasNoErrors();
        $this->assertSame('confirmed', $appointment->fresh()->status);
        $this->patch($url, ['status' => 'cancelled'])->assertSessionHasNoErrors();
        $this->assertContains('09:00', $this->slots());
        app(AppointmentBookingService::class)->book($this->organization->id, $this->bookingData());
        $this->patch($url, ['status' => 'pending'])->assertSessionHasErrors('time');
        $this->assertSame('cancelled', $appointment->fresh()->status);
        $this->patch($url, ['status' => 'inventado'])->assertSessionHasErrors('status');
    }

    public function test_historical_statuses_only_after_end_and_reactivation_uses_snapshot(): void
    {
        $this->admin();
        $appointment = $this->makeAppointment(['status' => 'cancelled']);
        $this->service->update(['duration_minutes' => 60]);
        $this->patch(route('admin.appointments.status', $appointment), ['status' => 'confirmed'])->assertSessionHasNoErrors();
        $this->assertSame(30, $appointment->fresh()->duration_minutes);
        $this->patch(route('admin.appointments.status', $appointment), ['status' => 'completed'])->assertSessionHasErrors('status');
        $this->travelTo(CarbonImmutable::parse('2026-10-05 10:00', config('acerca.timezone')));
        $this->patch(route('admin.appointments.status', $appointment), ['status' => 'completed'])->assertSessionHasNoErrors();
        $this->patch(route('admin.appointments.status', $appointment), ['status' => 'no_show'])->assertSessionHasNoErrors();
        $this->patch(route('admin.appointments.status', $appointment), ['status' => 'pending'])->assertSessionHasErrors('status');
    }

    public function test_reactivation_rechecks_hours_blocks_and_activity(): void
    {
        $this->admin();
        $appointment = $this->makeAppointment(['status' => 'cancelled']);
        $url = route('admin.appointments.status', $appointment);
        $this->staff->workingHours()->update(['is_active' => false]);
        $this->patch($url, ['status' => 'confirmed'])->assertSessionHasErrors('time');
        $this->staff->workingHours()->update(['is_active' => true]);
        $this->staff->scheduleBlocks()->create(['organization_id' => $this->organization->id, 'starts_at' => $appointment->starts_at, 'ends_at' => $appointment->ends_at]);
        $this->patch($url, ['status' => 'confirmed'])->assertSessionHasErrors('time');
        $this->staff->update(['is_active' => false]);
        $this->patch($url, ['status' => 'confirmed'])->assertSessionHasErrors('service_id');
    }

    public function test_demo_is_reusable_and_microsite_can_link_to_booking(): void
    {
        $this->seed(AgendaDemoSeeder::class);
        $this->seed(AgendaDemoSeeder::class);
        $demo = Organization::where('slug', 'barberia-acerca')->firstOrFail();
        $this->assertSame(3, $demo->services()->count());
        $this->assertSame(2, $demo->staffMembers()->count());
        $this->assertSame(24, $demo->workingHours()->count());
        $this->assertSame(1, $demo->appointments()->count());
        $this->get(route('booking.show', $demo->slug))->assertOk()->assertSee('Barbería Acerca');
        $this->admin();
        $microsite = $demo->microsites()->create(['slug' => 'barberia-demo', 'title' => 'Barbería']);
        $this->post(route('admin.microsites.links.store', $microsite), ['type' => 'appointment', 'label' => 'Reservar cita', 'url' => route('booking.show', $demo->slug), 'sort_order' => 0, 'is_active' => 1])->assertSessionHasNoErrors();
        $this->get('/c/barberia-demo')->assertOk()->assertSee(route('booking.show', $demo->slug));
    }
}
