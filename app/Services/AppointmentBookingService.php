<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\Organization;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AppointmentBookingService
{
    public function __construct(private AgendaTransaction $transaction, private AppointmentAvailabilityService $availability) {}

    public function book(int $organizationId, array $data, string $source = 'web'): Appointment
    {
        return $this->transaction->run($organizationId, function (Organization $organization) use ($organizationId, $data, $source) {
            // Recheck after acquiring the same organization lock used by commercial changes.
            if ($source === 'web' && ! app(SubscriptionStatusService::class)->canAcceptBookings($organization)) {
                throw ValidationException::withMessages(['time' => 'Este negocio no recibe reservas actualmente.']);
            }
            $branchId = empty($data['branch_id']) ? null : (int) $data['branch_id'];
            [, $service] = $this->availability->context($organizationId, (int) $data['service_id'], (int) $data['staff_member_id'], $branchId);
            $slots = $this->availability->slots($organizationId, $service->id, (int) $data['staff_member_id'], $branchId, $data['date']);
            if (! in_array($data['time'], $slots, true)) {
                throw ValidationException::withMessages(['time' => 'Ese horario ya no está disponible. Selecciona otro horario.']);
            }
            $start = $this->availability->localStart($data['date'], $data['time'])->utc();

            $appointment = new Appointment([
                'organization_id' => $organizationId, 'branch_id' => $branchId,
                'service_id' => $service->id, 'staff_member_id' => $data['staff_member_id'],
                'customer_name' => $data['customer_name'], 'customer_phone' => $data['customer_phone'],
                'customer_email' => $data['customer_email'] ?? null,
                'starts_at' => $start, 'ends_at' => $start->addMinutes($service->duration_minutes),
                'duration_minutes' => $service->duration_minutes, 'status' => 'pending', 'source' => $source,
                'public_reference' => Str::random(40),
            ]);
            app(AppointmentCustomerConfirmation::class)->prepare($appointment, $organization);
            $appointment->save();

            return $appointment;
        });
    }

    public function changeStatus(Appointment $appointment, string $status): Appointment
    {
        if (! array_key_exists($status, Appointment::STATUSES)) {
            throw ValidationException::withMessages(['status' => 'Estado inválido.']);
        }

        return $this->transaction->run($appointment->organization_id, function () use ($appointment, $status) {
            $appointment->refresh();
            if (in_array($status, Appointment::BLOCKING_STATUSES, true)
                && ! in_array($appointment->status, Appointment::BLOCKING_STATUSES, true)) {
                if ($appointment->starts_at->lt($this->availability->now())) {
                    throw ValidationException::withMessages(['status' => 'No puedes reactivar una cita pasada.']);
                }
                [, , $staff] = $this->availability->context($appointment->organization_id, $appointment->service_id, $appointment->staff_member_id, $appointment->branch_id);
                // Use the original duration snapshot, not the current service duration.
                $this->availability->assertIntervalFree($staff, $appointment->branch_id, $appointment->starts_at, $appointment->ends_at, $appointment->id);
            }
            if (in_array($status, ['completed', 'no_show'], true) && $appointment->ends_at->gt($this->availability->now())) {
                throw ValidationException::withMessages(['status' => 'Marca una cita como histórica después de su hora de fin.']);
            }
            $appointment->update(['status' => $status]);

            return $appointment;
        });
    }
}
