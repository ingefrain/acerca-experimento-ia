<?php

namespace Tests\Concerns;

use App\Models\Appointment;
use App\Models\Branch;
use App\Models\Organization;
use App\Models\Service;
use App\Models\StaffMember;
use App\Services\AppointmentAvailabilityService;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

trait CreatesAgenda
{
    protected Organization $organization;

    protected Branch $branch;

    protected Service $service;

    protected StaffMember $staff;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-10-05 08:00:00', 'America/Mexico_City'));
        $this->organization = Organization::create(['name' => 'Barbería Prueba', 'slug' => 'barberia-prueba']);
        $this->branch = $this->organization->branches()->create(['name' => 'Centro', 'slug' => 'centro']);
        $this->service = $this->organization->services()->create(['branch_id' => $this->branch->id, 'name' => 'Corte', 'duration_minutes' => 30]);
        $this->staff = $this->organization->staffMembers()->create(['branch_id' => $this->branch->id, 'name' => 'Diego']);
        $this->staff->services()->attach($this->service);
        foreach ([['09:00:00', '14:00:00'], ['16:00:00', '20:00:00']] as [$start, $end]) {
            $this->staff->workingHours()->create(['organization_id' => $this->organization->id, 'branch_id' => $this->branch->id, 'day_of_week' => 1, 'start_time' => $start, 'end_time' => $end]);
        }
    }

    protected function bookingData(array $overrides = []): array
    {
        return array_merge([
            'branch_id' => $this->branch->id, 'service_id' => $this->service->id, 'staff_member_id' => $this->staff->id,
            'date' => '2026-10-05', 'time' => '09:00', 'customer_name' => 'Cliente Prueba',
            'customer_phone' => '5512345678', 'customer_email' => 'cliente@example.com',
        ], $overrides);
    }

    protected function makeAppointment(array $overrides = []): Appointment
    {
        $start = CarbonImmutable::parse('2026-10-05 09:00', config('acerca.timezone'))->utc();

        return Appointment::create(array_merge([
            'organization_id' => $this->organization->id, 'branch_id' => $this->branch->id,
            'service_id' => $this->service->id, 'staff_member_id' => $this->staff->id,
            'customer_name' => 'Cliente privado', 'customer_phone' => '5598765432', 'customer_email' => 'privado@example.com',
            'starts_at' => $start, 'ends_at' => $start->addMinutes(30), 'duration_minutes' => 30, 'status' => 'pending',
        ], $overrides));
    }

    protected function slots(string $date = '2026-10-05'): array
    {
        return app(AppointmentAvailabilityService::class)->slots($this->organization->id, $this->service->id, $this->staff->id, $this->branch->id, $date);
    }

    protected function assertValidation(string $field, callable $callback): void
    {
        try {
            $callback();
            $this->fail('Expected a validation error for '.$field);
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey($field, $exception->errors());
        }
    }
}
