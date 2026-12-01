<?php

namespace App\Notifications;

use App\Models\Appointment;
use App\Notifications\Channels\SafeMailChannel;
use Illuminate\Notifications\Messages\MailMessage;

class AppointmentCreated extends FoundationNotification
{
    public function __construct(public array $details)
    {
        parent::__construct();
    }

    public function via(object $notifiable): array
    {
        return [SafeMailChannel::class];
    }

    public function shouldSend(object $notifiable, string $channel): bool
    {
        return Appointment::withoutGlobalScope('tenant')->whereKey($this->details['id'])
            ->where('organization_id', $this->details['organization_id'])
            ->where('customer_email', $notifiable->routeNotificationFor('mail'))
            ->whereIn('status', Appointment::BLOCKING_STATUSES)->exists();
    }

    public function toMail(object $notifiable): MailMessage
    {
        $message = (new MailMessage)->subject('Tu cita en '.$this->details['business'])
            ->greeting('Recibimos tu reserva')->line('Negocio: '.$this->details['business'])
            ->line('Servicio: '.$this->details['service'])->line('Profesional: '.$this->details['staff'])
            ->line('Fecha y hora: '.$this->details['when'])
            ->salutation('ACERCA');
        if (! empty($this->details['confirmation_url'])) {
            $message->line('Abre el enlace antes de la hora de tu cita para verificar tu reserva. El negocio revisará tu solicitud por separado.')
                ->action('Confirmar mi cita', $this->details['confirmation_url']);
        }

        return $message->line('*Los horarios mostrados corresponden a la zona horaria de '.__((string) config('acerca.timezone')).'.*');
    }
}
