<?php

namespace App\Notifications;

use App\Models\Appointment;
use App\Models\Organization;
use App\Notifications\Channels\SafeMailChannel;
use Illuminate\Notifications\Messages\MailMessage;

class AppointmentCreatedForBusiness extends FoundationNotification
{
    public function __construct(public int $appointmentId, public int $organizationId)
    {
        parent::__construct();
    }

    public function via(object $notifiable): array
    {
        return [SafeMailChannel::class];
    }

    public function shouldSend(object $notifiable, string $channel): bool
    {
        // Revalidate the recipient when the queued job runs, not just when it is created.
        return Organization::withoutGlobalScope('tenant')->whereKey($this->organizationId)
            ->where('email', $notifiable->routeNotificationFor('mail'))->exists()
            && Appointment::withoutGlobalScope('tenant')->whereKey($this->appointmentId)
                ->where('organization_id', $this->organizationId)
                ->whereIn('status', Appointment::BLOCKING_STATUSES)->exists();
    }

    public function toMail(object $notifiable): MailMessage
    {
        $appointment = Appointment::withoutGlobalScope('tenant')->whereKey($this->appointmentId)
            ->where('organization_id', $this->organizationId)->with(['organization', 'service', 'staffMember', 'branch'])->firstOrFail();
        $timezone = config('acerca.timezone');

        return (new MailMessage)->subject('Nueva cita en '.$appointment->organization->name)
            ->greeting('Se registró una nueva cita')
            ->line('Negocio: '.$appointment->organization->name)
            ->line('Solicitante: '.$appointment->customer_name)
            ->line('Teléfono: '.$appointment->customer_phone)
            ->line('Email: '.($appointment->customer_email ?: 'No proporcionado'))
            ->line('Servicio: '.$appointment->service->name)
            ->line('Profesional: '.$appointment->staffMember->name)
            ->line('Sucursal: '.($appointment->branch?->name ?? 'General'))
            ->line('Fecha y hora: '.$appointment->starts_at->setTimezone($timezone)->format('d/m/Y H:i'))
            ->line('Fin: '.$appointment->ends_at->setTimezone($timezone)->format('H:i').' · Duración: '.$appointment->duration_minutes.' minutos')
            ->line('Estado de la cita: '.Appointment::STATUSES[$appointment->status])
            ->line('Verificación del solicitante: '.($appointment->customer_confirmed_at ? 'Correo confirmado' : ($appointment->requires_customer_confirmation ? 'Pendiente' : 'No requerida')))
            ->action('Ver cita en Agenda', route('admin.appointments.show', $appointment))
            ->line('*Los horarios mostrados corresponden a la zona horaria de '.__((string) $timezone).'.*')
            ->salutation('ACERCA');
    }
}
