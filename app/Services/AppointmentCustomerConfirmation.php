<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\Organization;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AppointmentCustomerConfirmation
{
    public function prepare(Appointment $appointment, Organization $organization): void
    {
        if (! $organization->requires_customer_confirmation || $appointment->source !== 'web') {
            return;
        }
        if (! filter_var($appointment->customer_email, FILTER_VALIDATE_EMAIL)) {
            throw ValidationException::withMessages(['customer_email' => 'Escribe tu email para confirmar la reserva.']);
        }
        if (! app(NotificationDispatcher::class)->canDeliverEmail()) {
            throw ValidationException::withMessages(['customer_email' => 'El correo de confirmación no está disponible. Comunícate con el negocio.']);
        }
        $appointment->requires_customer_confirmation = true;
        $appointment->customerConfirmationToken = Str::random(64);
        $appointment->confirmation_token_hash = hash('sha256', $appointment->customerConfirmationToken);
    }

    public function url(Appointment $appointment, string $token): string
    {
        return route('booking.verify', [$appointment->organization->slug, $appointment->public_reference, $token]);
    }

    public function verify(Organization $organization, string $reference, string $token): array
    {
        return app(AgendaTransaction::class)->run($organization->id, function () use ($organization, $reference, $token) {
            $appointment = $organization->appointments()->where('public_reference', $reference)->first();
            if (! $appointment || ! $appointment->requires_customer_confirmation
                || strlen($token) !== 64 || ! hash_equals((string) $appointment->confirmation_token_hash, hash('sha256', $token))) {
                return ['result' => 'invalid', 'appointment' => null];
            }
            if ($appointment->customer_confirmed_at) {
                return ['result' => 'already', 'appointment' => $appointment];
            }
            if ($appointment->starts_at->lte(now()) || ! in_array($appointment->status, Appointment::BLOCKING_STATUSES, true)) {
                return ['result' => 'expired', 'appointment' => null];
            }
            $appointment->customer_confirmed_at = now();
            $appointment->save();

            return ['result' => 'verified', 'appointment' => $appointment];
        });
    }
}
