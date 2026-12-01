<?php

namespace App\Services;

use App\Http\Requests\WeeklyScheduleRequest;
use App\Models\Appointment;
use App\Models\Organization;
use App\Models\ScheduleBlock;
use App\Models\Service;
use App\Models\StaffMember;
use App\Models\WorkingHour;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class AgendaConfigurationService
{
    public function __construct(private AgendaTransaction $transaction, private AppointmentAvailabilityService $availability) {}

    public function saveResource(Service|StaffMember $resource, array $data): Service|StaffMember
    {
        $organizationId = (int) $data['organization_id'];
        if ($resource->exists && $resource->organization_id !== $organizationId) {
            throw ValidationException::withMessages(['organization_id' => 'La organización de un recurso existente no puede cambiar.']);
        }

        return $this->transaction->run($organizationId, function (Organization $organization) use ($resource, $data) {
            if ($resource->exists) {
                $resource->refresh();
            }
            if ($resource instanceof StaffMember && $data['is_active'] && (! $resource->exists || ! $resource->is_active)) {
                app(AgendaStaffCapacity::class)->assertAvailable($organization);
            }
            if ($resource instanceof StaffMember && $resource->exists && $resource->is_active && ! $data['is_active']) {
                $this->deactivateStaff($resource, $data);
            }
            $branchId = empty($data['branch_id']) ? null : (int) $data['branch_id'];
            $this->validateBranch($organization, $branchId);
            if ($resource->exists && $resource->branch_id !== $branchId && (
                $resource->appointments()->exists() || ($resource instanceof StaffMember && ($resource->workingHours()->exists() || $resource->scheduleBlocks()->exists()))
            )) {
                throw ValidationException::withMessages(['branch_id' => 'Este recurso tiene citas u horarios. Conserva su sucursal y crea otro recurso para una ubicación distinta.']);
            }
            $ids = $data['assigned_ids'] ?? [];
            $related = $resource instanceof Service ? $organization->staffMembers() : $organization->services();
            $assigned = $related->whereIn('id', $ids)->get();
            if ($assigned->count() !== count($ids) || $assigned->contains(fn ($item) => $item->branch_id !== null && $branchId !== null && $item->branch_id !== $branchId)) {
                throw ValidationException::withMessages(['assigned_ids' => 'Las asignaciones deben pertenecer a la misma organización y a sucursales compatibles.']);
            }
            unset($data['assigned_ids'], $data['confirm_cancellations'], $data['expected_future_count']);
            $resource->fill($data + ['branch_id' => null])->save();
            ($resource instanceof Service ? $resource->staffMembers() : $resource->services())->sync($ids);

            return $resource;
        });
    }

    public function toggle(Service|StaffMember $resource, array $data = []): void
    {
        if ($resource instanceof StaffMember && ! array_key_exists('is_active', $data)) {
            throw ValidationException::withMessages(['is_active' => 'Indica el estado deseado del profesional.']);
        }
        $this->transaction->run($resource->organization_id, function (Organization $organization) use ($resource, $data) {
            $resource->refresh();
            $active = array_key_exists('is_active', $data) ? (bool) $data['is_active'] : ! $resource->is_active;
            if ($active === $resource->is_active) {
                return;
            }
            if ($resource instanceof StaffMember) {
                if ($active) {
                    app(AgendaStaffCapacity::class)->assertAvailable($organization);
                } else {
                    $this->deactivateStaff($resource, $data);
                }
            }
            $resource->update(['is_active' => $active]);
        });
    }

    public function futureAppointments(StaffMember $staff): \Illuminate\Database\Eloquent\Builder
    {
        return $staff->appointments()->getQuery()->whereIn('status', Appointment::BLOCKING_STATUSES)->where('starts_at', '>', now());
    }

    private function deactivateStaff(StaffMember $staff, array $data): void
    {
        $appointments = $this->futureAppointments($staff)->orderBy('id')->lockForUpdate()->get();
        if ($appointments->isNotEmpty() && (! ($data['confirm_cancellations'] ?? false)
            || (int) ($data['expected_future_count'] ?? -1) !== $appointments->count())) {
            throw ValidationException::withMessages(['is_active' => 'Confirma la desactivación: se cancelarán '.$appointments->count().' citas futuras. Recarga la página si cambió la cantidad.']);
        }
        foreach ($appointments as $appointment) {
            $appointment->forceFill(['status' => 'cancelled', 'cancelled_at' => now(), 'cancelled_by' => auth()->id(),
                'cancellation_reason' => 'Profesional ya no disponible', 'cancellation_notice_status' => 'pending'])->save();
            app(NotificationDispatcher::class)->appointmentCancelled($appointment);
        }
    }

    public function saveHour(StaffMember $staff, array $data, ?WorkingHour $hour = null): WorkingHour
    {
        return $this->transaction->run($staff->organization_id, function (Organization $organization) use ($staff, $data, $hour) {
            $staff->refresh();
            $branchId = empty($data['branch_id']) ? null : (int) $data['branch_id'];
            $this->validateBranch($organization, $branchId, $staff);
            $query = $staff->workingHours()->where('day_of_week', $data['day_of_week'])->when($hour, fn ($q) => $q->whereKeyNot($hour->id));
            if ((clone $query)->where('start_time', $data['start_time'].':00')->where('end_time', $data['end_time'].':00')->exists()) {
                throw ValidationException::withMessages(['start_time' => 'Este rango ya existe.']);
            }
            if ($data['is_active'] && $query->where('is_active', true)->where('start_time', '<', $data['end_time'].':00')->where('end_time', '>', $data['start_time'].':00')->exists()) {
                throw ValidationException::withMessages(['start_time' => 'El rango se superpone con otro horario activo del profesional.']);
            }
            $hour ??= new WorkingHour;
            $hour->fill($data);
            $hour->fill(['organization_id' => $organization->id, 'staff_member_id' => $staff->id, 'branch_id' => $branchId,
                'start_time' => $data['start_time'].':00', 'end_time' => $data['end_time'].':00'])->save();
            $this->assertFutureAppointmentsCovered($staff);

            return $hour;
        });
    }

    public function deleteHour(StaffMember $staff, WorkingHour $hour): void
    {
        $this->transaction->run($staff->organization_id, function () use ($staff, $hour) {
            $hour->delete();
            $this->assertFutureAppointmentsCovered($staff);
        });
    }

    public function saveWeek(StaffMember $staff, array $data): void
    {
        $data = Validator::make($data, WeeklyScheduleRequest::scheduleRules())->validate();
        $ranges = [];
        foreach ($data['ranges'] ?? [] as $index => $range) {
            $start = $range['start_time'];
            $end = $range['end_time'];
            if (! empty($range['break_start'])) {
                if ($range['break_start'] <= $start || $range['break_end'] >= $end || $range['break_end'] <= $range['break_start']) {
                    throw ValidationException::withMessages(["ranges.$index.break_start" => 'El descanso debe quedar dentro del horario y dejar tiempo de atención antes y después.']);
                }
                $ranges[] = [$start, $range['break_start']];
                $ranges[] = [$range['break_end'], $end];
            } else {
                $ranges[] = [$start, $end];
            }
        }
        usort($ranges, fn ($a, $b) => strcmp($a[0], $b[0]));
        foreach ($ranges as $index => $range) {
            if ($index && $range[0] < $ranges[$index - 1][1]) {
                throw ValidationException::withMessages(['ranges' => 'Los rangos no pueden superponerse.']);
            }
        }

        $this->transaction->run($staff->organization_id, function (Organization $organization) use ($staff, $data, $ranges) {
            $staff->refresh();
            $branchId = empty($data['branch_id']) ? null : (int) $data['branch_id'];
            $this->validateBranch($organization, $branchId, $staff);
            // Replace only selected days in this branch; other branches remain untouched.
            $selected = $staff->workingHours()->whereIn('day_of_week', $data['days'])->where('branch_id', $branchId);
            if ($selected->exists() && empty($data['replace_existing'])) {
                throw ValidationException::withMessages(['replace_existing' => 'Los días seleccionados ya tienen horarios. Confirma su reemplazo antes de aplicar.']);
            }
            $selected->delete();
            foreach ($data['days'] as $day) {
                foreach ($ranges as [$start, $end]) {
                    $remaining = $staff->workingHours()->where('day_of_week', $day);
                    if ((clone $remaining)->where('start_time', $start.':00')->where('end_time', $end.':00')->exists()
                        || $remaining->where('is_active', true)->where('start_time', '<', $end.':00')->where('end_time', '>', $start.':00')->exists()) {
                        throw ValidationException::withMessages(['ranges' => 'El horario se superpone con otro rango del profesional en otra sucursal.']);
                    }
                    $staff->workingHours()->create(['organization_id' => $organization->id, 'branch_id' => $branchId,
                        'day_of_week' => $day, 'start_time' => $start.':00', 'end_time' => $end.':00', 'is_active' => true]);
                }
            }
            $this->assertFutureAppointmentsCovered($staff, 'Este horario no puede aplicarse porque existen citas futuras fuera del nuevo rango.');
        });
    }

    public function createBlock(StaffMember $staff, array $data): ScheduleBlock
    {
        return $this->transaction->run($staff->organization_id, function (Organization $organization) use ($staff, $data) {
            $staff->refresh();
            $branchId = empty($data['branch_id']) ? null : (int) $data['branch_id'];
            $this->validateBranch($organization, $branchId, $staff);
            $start = CarbonImmutable::createFromFormat('!Y-m-d\TH:i', $data['starts_at'], config('acerca.timezone'))->utc();
            $end = CarbonImmutable::createFromFormat('!Y-m-d\TH:i', $data['ends_at'], config('acerca.timezone'))->utc();
            if ($end->lte($start) || $end->lte($this->availability->now())) {
                throw ValidationException::withMessages(['ends_at' => 'El fin debe ser posterior al inicio y estar en el futuro.']);
            }
            if ($staff->appointments()->whereIn('status', Appointment::BLOCKING_STATUSES)->where('starts_at', '<', $end)->where('ends_at', '>', $start)->exists()) {
                throw ValidationException::withMessages(['starts_at' => 'El bloqueo coincide con una cita pendiente o confirmada. Gestiona esa cita primero.']);
            }

            return $staff->scheduleBlocks()->create([
                'organization_id' => $organization->id, 'branch_id' => $branchId,
                'starts_at' => $start, 'ends_at' => $end, 'reason' => $data['reason'] ?? null,
            ]);
        });
    }

    public function deleteBlock(StaffMember $staff, ScheduleBlock $block): void
    {
        $this->transaction->run($staff->organization_id, fn () => $block->delete());
    }

    private function validateBranch(Organization $organization, ?int $branchId, ?StaffMember $staff = null): void
    {
        if (($branchId !== null && ! $organization->branches()->whereKey($branchId)->exists())
            || ($staff?->branch_id !== null && $staff->branch_id !== $branchId)) {
            throw ValidationException::withMessages(['branch_id' => 'Selecciona una sucursal compatible con la organización y el profesional.']);
        }
    }

    private function assertFutureAppointmentsCovered(StaffMember $staff, string $message = 'El cambio dejaría una cita pendiente o confirmada fuera de horario. Gestiona esa cita primero.'): void
    {
        foreach ($staff->appointments()->whereIn('status', Appointment::BLOCKING_STATUSES)->where('ends_at', '>', now())->get() as $appointment) {
            if (! $this->availability->fitsWorkingHours($staff, $appointment->branch_id, $appointment->starts_at, $appointment->ends_at)) {
                throw ValidationException::withMessages(['start_time' => $message]);
            }
        }
    }
}
