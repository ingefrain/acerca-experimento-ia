<?php

namespace App\Notifications;

use App\Models\Appointment;
use App\Notifications\Channels\SafeMailChannel;
use Illuminate\Notifications\Messages\MailMessage;
use Throwable;

class AppointmentCancelled extends FoundationNotification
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
        return $this->record()->where('customer_email', $notifiable->routeNotificationFor('mail'))
            ->where('status', 'cancelled')->whereIn('cancellation_notice_status', ['pending', 'queued'])->exists();
    }

    public function record(): \Illuminate\Database\Eloquent\Builder
    {
        return Appointment::withoutGlobalScope('tenant')->whereKey($this->details['id'])
            ->where('organization_id', $this->details['organization_id'])->where('cancelled_at', $this->details['cancelled_at']);
    }

    public function failed(Throwable $exception): void
    {
        $this->record()->update(['cancellation_notice_status' => 'failed']);
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->subject('Cita cancelada en '.$this->details['business'])
            ->greeting('Tu cita fue cancelada')->line('Negocio: '.$this->details['business'])
            ->line('Fecha y hora: '.$this->details['when'])
            ->line('El profesional asignado ya no se encuentra disponible. Debes realizar una nueva reservación.')
            ->action('Reservar otra cita', $this->details['url'])->salutation('ACERCA');
    }
}
