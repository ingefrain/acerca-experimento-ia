<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Services\AppointmentAvailabilityService;
use App\Services\AppointmentBookingService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesAgenda;
use Tests\TestCase;

class AgendaAvailabilityTest extends TestCase
{
    use CreatesAgenda, RefreshDatabase;

    public function test_slots_fit_complete_duration_and_split_working_hours(): void
    {
        $this->service->update(['duration_minutes' => 60]);
        $slots = $this->slots();
        $this->assertSame('09:00', $slots[0]);
        $this->assertContains('09:15', $slots);
        $this->assertContains('13:00', $slots);
        $this->assertNotContains('13:15', $slots);
        $this->assertNotContains('14:00', $slots);
        $this->assertNotContains('15:45', $slots);
        $this->assertSame('19:00', end($slots));
        $this->assertSame([], $this->slots('2026-10-06'));
    }

    public function test_non_aligned_working_hours_use_quarter_hour_grid(): void
    {
        $this->staff->workingHours()->first()->update(['start_time' => '09:10:00']);
        $this->assertSame('09:15', $this->slots()[0]);
    }

    public function test_blocks_remove_every_overlapping_slot_but_allow_touching_boundaries(): void
    {
        $start = CarbonImmutable::parse('2026-10-05 10:00', config('acerca.timezone'))->utc();
        $this->staff->scheduleBlocks()->create(['organization_id' => $this->organization->id, 'branch_id' => $this->branch->id, 'starts_at' => $start, 'ends_at' => $start->addHour()]);
        $slots = $this->slots();
        $this->assertContains('09:30', $slots);
        $this->assertNotContains('09:45', $slots);
        $this->assertNotContains('10:45', $slots);
        $this->assertContains('11:00', $slots);
    }

    public function test_pending_and_confirmed_block_but_cancelled_and_historical_statuses_do_not(): void
    {
        $appointment = $this->makeAppointment();
        foreach (['pending', 'confirmed'] as $status) {
            $appointment->update(['status' => $status]);
            $this->assertNotContains('09:00', $this->slots());
            $this->assertNotContains('09:15', $this->slots());
            $this->assertContains('09:30', $this->slots());
        }
        foreach (['cancelled', 'completed', 'no_show'] as $status) {
            $appointment->update(['status' => $status]);
            $this->assertContains('09:00', $this->slots());
        }
    }

    public function test_notice_uses_local_time_and_exact_boundary(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-10-05 08:16:00', config('acerca.timezone')));
        $this->assertSame('09:30', $this->slots()[0]);
        $this->travelTo(CarbonImmutable::parse('2026-10-05 08:15:00', config('acerca.timezone')));
        $this->assertSame('09:15', $this->slots()[0]);
    }

    public function test_horizon_includes_day_sixty_and_rejects_past_and_day_sixty_one(): void
    {
        $availability = app(AppointmentAvailabilityService::class);
        $this->assertSame('2026-12-04', $availability->validateDate('2026-12-04')->toDateString());
        $this->assertValidation('date', fn () => $this->slots('2026-12-05'));
        $this->assertValidation('date', fn () => $this->slots('2026-10-04'));
        $this->assertValidation('date', fn () => $this->slots('not-a-date'));
    }

    public function test_booking_near_midnight_keeps_local_day_and_saves_utc(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-10-05 21:00', config('acerca.timezone')));
        $this->staff->workingHours()->create(['organization_id' => $this->organization->id, 'branch_id' => $this->branch->id, 'day_of_week' => 1, 'start_time' => '22:00:00', 'end_time' => '23:59:00']);
        $appointment = app(AppointmentBookingService::class)->book($this->organization->id, $this->bookingData(['time' => '23:00']));
        $this->assertSame('2026-10-06 05:00', $appointment->fresh()->starts_at->utc()->format('Y-m-d H:i'));
        $this->assertSame('2026-10-05 23:00', $appointment->fresh()->starts_at->setTimezone(config('acerca.timezone'))->format('Y-m-d H:i'));
    }

    public function test_incompatible_service_staff_and_inactive_resources_are_rejected(): void
    {
        $this->staff->services()->detach();
        $this->assertValidation('staff_member_id', fn () => $this->slots());
        $this->staff->services()->attach($this->service);
        $this->service->update(['is_active' => false]);
        $this->assertValidation('service_id', fn () => $this->slots());
        $this->service->update(['is_active' => true]);
        $this->staff->update(['is_active' => false]);
        $this->assertValidation('service_id', fn () => $this->slots());
    }

    public function test_other_organization_or_branch_cannot_be_used(): void
    {
        $other = Organization::create(['name' => 'Otro negocio', 'slug' => 'otro']);
        $availability = app(AppointmentAvailabilityService::class);
        $this->assertValidation('service_id', fn () => $availability->slots($other->id, $this->service->id, $this->staff->id, $this->branch->id, '2026-10-05'));
        $branch = $other->branches()->create(['name' => 'Ajena', 'slug' => 'ajena']);
        $this->assertValidation('branch_id', fn () => $availability->slots($this->organization->id, $this->service->id, $this->staff->id, $branch->id, '2026-10-05'));
        $branch = $this->organization->branches()->create(['name' => 'Norte', 'slug' => 'norte']);
        $this->assertValidation('branch_id', fn () => $availability->slots($this->organization->id, $this->service->id, $this->staff->id, $branch->id, '2026-10-05'));
        $this->assertValidation('branch_id', fn () => $availability->slots($this->organization->id, $this->service->id, $this->staff->id, null, '2026-10-05'));
    }

    public function test_general_resources_respect_branch_hours_and_cross_branch_occupancy(): void
    {
        $north = $this->organization->branches()->create(['name' => 'Norte', 'slug' => 'norte']);
        $this->service->update(['branch_id' => null]);
        $this->staff->update(['branch_id' => null]);
        $availability = app(AppointmentAvailabilityService::class);
        $this->assertSame([], $availability->slots($this->organization->id, $this->service->id, $this->staff->id, $north->id, '2026-10-05'));
        $this->staff->workingHours()->update(['branch_id' => null]);
        $this->makeAppointment();
        $slots = $availability->slots($this->organization->id, $this->service->id, $this->staff->id, $north->id, '2026-10-05');
        $this->assertNotContains('09:00', $slots);
        $this->assertContains('09:30', $slots);
    }

    public function test_inactive_hours_branch_and_organization_cannot_be_booked(): void
    {
        $this->staff->workingHours()->update(['is_active' => false]);
        $this->assertSame([], $this->slots());
        $this->branch->update(['is_active' => false]);
        $this->assertValidation('branch_id', fn () => $this->slots());
        $this->organization->update(['is_active' => false]);
        $this->assertValidation('service_id', fn () => $this->slots());
    }
}
