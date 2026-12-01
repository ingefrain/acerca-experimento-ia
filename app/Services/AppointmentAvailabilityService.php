<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\Organization;
use App\Models\Service;
use App\Models\StaffMember;
use App\Models\WorkingHour;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class AppointmentAvailabilityService
{
    public function now(): CarbonImmutable
    {
        return CarbonImmutable::now(config('acerca.timezone'));
    }

    public function localStart(string $date, string $time): CarbonImmutable
    {
        Validator::make(compact('date', 'time'), [
            'date' => ['required', 'date_format:Y-m-d'],
            'time' => ['required', 'date_format:H:i'],
        ])->validate();

        return CarbonImmutable::createFromFormat('!Y-m-d H:i', "$date $time", config('acerca.timezone'));
    }

    public function validateDate(string $date): CarbonImmutable
    {
        $day = $this->localStart($date, '00:00');
        if ($day->lt($this->now()->startOfDay()) || $day->gt($this->now()->startOfDay()->addDays(config('acerca.booking_horizon_days')))) {
            throw ValidationException::withMessages(['date' => 'Selecciona una fecha desde hoy y dentro de los próximos '.config('acerca.booking_horizon_days').' días.']);
        }

        return $day;
    }

    public function context(int $organizationId, int $serviceId, int $staffId, ?int $branchId): array
    {
        $organization = Organization::findOrFail($organizationId);
        $service = $organization->services()->find($serviceId);
        $staff = $organization->staffMembers()->find($staffId);
        if (! $organization->is_active || ! $service?->is_active || ! $staff?->is_active) {
            throw ValidationException::withMessages(['service_id' => 'El servicio o profesional no está disponible en este negocio.']);
        }
        if ($branchId !== null && ! $organization->branches()->whereKey($branchId)->where('is_active', true)->exists()) {
            throw ValidationException::withMessages(['branch_id' => 'La sucursal no está disponible en este negocio.']);
        }
        if ($branchId === null && $organization->branches()->where('is_active', true)->exists()) {
            throw ValidationException::withMessages(['branch_id' => 'Selecciona una sucursal.']);
        }
        foreach ([$service, $staff] as $resource) {
            if ($resource->branch_id !== null && (int) $resource->branch_id !== $branchId) {
                throw ValidationException::withMessages(['branch_id' => 'El servicio y profesional deben atender en la sucursal seleccionada.']);
            }
        }
        if (! $service->staffMembers()->whereKey($staffId)->exists()) {
            throw ValidationException::withMessages(['staff_member_id' => 'Este profesional no atiende este servicio.']);
        }

        return [$organization, $service, $staff];
    }

    public function slots(int $organizationId, int $serviceId, int $staffId, ?int $branchId, string $date): array
    {
        $day = $this->validateDate($date);
        [, $service, $staff] = $this->context($organizationId, $serviceId, $staffId, $branchId);
        $hours = $this->hours($staff, $branchId, $day->dayOfWeekIso)->get();
        $busy = $this->busyIntervals($staff, $day->utc(), $day->addDay()->utc());
        $notice = $this->now()->addMinutes(config('acerca.minimum_booking_notice_minutes'));
        $slots = [];

        foreach ($hours as $hour) {
            foreach ($this->rangeStarts($date, $hour, $service->duration_minutes) as $start) {
                $end = $start->addMinutes($service->duration_minutes);
                if ($start->gte($notice) && ! $busy->contains(fn ($item) => $item->starts_at->lt($end) && $item->ends_at->gt($start))) {
                    $slots[$start->format('H:i')] = $start->format('H:i');
                }
            }
        }
        sort($slots);

        return array_values($slots);
    }

    /** Available professionals indexed by start time for the selected service. */
    public function slotsByProfessional(int $organizationId, int $serviceId, ?int $branchId, string $date): array
    {
        $this->validateDate($date);
        $organization = Organization::findOrFail($organizationId);
        $service = $organization->services()->where('is_active', true)->find($serviceId);
        if (! $service) {
            throw ValidationException::withMessages(['service_id' => 'El servicio no está disponible en este negocio.']);
        }
        if (! $organization->is_active || ($service->branch_id !== null && (int) $service->branch_id !== $branchId)
            || ($branchId !== null && ! $organization->branches()->whereKey($branchId)->where('is_active', true)->exists())
            || ($branchId === null && $organization->branches()->where('is_active', true)->exists())) {
            throw ValidationException::withMessages(['branch_id' => 'Selecciona una sucursal disponible para este servicio.']);
        }
        $professionals = $service->staffMembers()->where('organization_id', $organizationId)->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('branch_id')->when($branchId, fn ($q) => $q->orWhere('branch_id', $branchId)))
            ->orderBy('name')->get();
        $result = [];
        foreach ($professionals as $professional) {
            foreach ($this->slots($organizationId, $serviceId, $professional->id, $branchId, $date) as $time) {
                $result[$time][] = $professional;
            }
        }
        ksort($result);

        return $result;
    }

    public function supportsConfiguration(Organization $organization, Service $service, StaffMember $staff, WorkingHour $hour, array $activeBranchIds): bool
    {
        if (! $organization->is_active || ! $service->is_active || ! $staff->is_active || ! $hour->is_active
            || (int) $service->organization_id !== (int) $organization->id
            || (int) $staff->organization_id !== (int) $organization->id
            || (int) $hour->organization_id !== (int) $organization->id
            || (int) $hour->staff_member_id !== (int) $staff->id
            || ! $staff->services->contains('id', $service->id)) {
            return false;
        }

        return $this->supportsBranchConfiguration($service, $staff, $hour, $activeBranchIds)
            && $this->workingHourFitsDuration($service, $hour);
    }

    public function supportsBranchConfiguration(Service $service, StaffMember $staff, WorkingHour $hour, array $activeBranchIds): bool
    {
        return empty($activeBranchIds)
            ? $service->branch_id === null && $staff->branch_id === null && $hour->branch_id === null
            : collect($activeBranchIds)->contains(fn ($branchId) => collect([$service->branch_id, $staff->branch_id, $hour->branch_id])
                ->every(fn ($resourceBranch) => $resourceBranch === null || (int) $resourceBranch === (int) $branchId));
    }

    public function workingHourFitsDuration(Service $service, WorkingHour $hour): bool
    {
        // Structural check: ignore notice, bookings and date horizon, but use the same grid.
        foreach ($this->rangeStarts('2000-01-03', $hour, $service->duration_minutes) as $start) {
            return true;
        }

        return false;
    }

    private function rangeStarts(string $date, WorkingHour $hour, int $duration): \Generator
    {
        $interval = max(1, (int) config('acerca.booking_slot_interval_minutes'));
        $start = $this->localStart($date, substr($hour->start_time, 0, 5));
        $limit = $this->localStart($date, substr($hour->end_time, 0, 5));
        $remainder = ($start->hour * 60 + $start->minute) % $interval;
        if ($remainder) {
            $start = $start->addMinutes($interval - $remainder);
        }
        for (; $start->addMinutes($duration)->lte($limit); $start = $start->addMinutes($interval)) {
            yield $start;
        }
    }

    public function fitsWorkingHours(StaffMember $staff, ?int $branchId, CarbonImmutable $start, CarbonImmutable $end): bool
    {
        $start = $start->setTimezone(config('acerca.timezone'));
        $end = $end->setTimezone(config('acerca.timezone'));
        if ($start->toDateString() !== $end->toDateString()) {
            return false;
        }

        return $this->hours($staff, $branchId, $start->dayOfWeekIso)
            ->where('start_time', '<=', $start->format('H:i:s'))
            ->where('end_time', '>=', $end->format('H:i:s'))->exists();
    }

    public function assertIntervalFree(StaffMember $staff, ?int $branchId, CarbonImmutable $start, CarbonImmutable $end, ?int $exceptAppointment = null): void
    {
        if (! $this->fitsWorkingHours($staff, $branchId, $start, $end)
            || $this->busyIntervals($staff, $start->utc(), $end->utc(), $exceptAppointment)->isNotEmpty()) {
            throw ValidationException::withMessages(['time' => 'Ese horario ya no está disponible. Selecciona otro horario.']);
        }
    }

    private function hours(StaffMember $staff, ?int $branchId, int $day)
    {
        return $staff->workingHours()->where('organization_id', $staff->organization_id)
            ->where('is_active', true)->where('day_of_week', $day)
            ->where(fn ($query) => $query->whereNull('branch_id')->when($branchId, fn ($q) => $q->orWhere('branch_id', $branchId)));
    }

    private function busyIntervals(StaffMember $staff, CarbonImmutable $start, CarbonImmutable $end, ?int $except = null)
    {
        // The same person cannot attend simultaneous appointments in two branches.
        $appointments = $staff->appointments()->whereIn('status', Appointment::BLOCKING_STATUSES)
            ->when($except, fn ($query) => $query->where('id', '!=', $except))
            ->where('starts_at', '<', $end)->where('ends_at', '>', $start)->get(['starts_at', 'ends_at']);
        $blocks = $staff->scheduleBlocks()->where('starts_at', '<', $end)->where('ends_at', '>', $start)->get(['starts_at', 'ends_at']);

        return $appointments->toBase()->concat($blocks);
    }
}
