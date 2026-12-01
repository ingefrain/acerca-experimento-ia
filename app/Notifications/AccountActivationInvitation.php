<?php

namespace App\Notifications;

use App\Notifications\Channels\SafeMailChannel;
use App\Services\AccountActivationService;
use Illuminate\Notifications\Messages\MailMessage;

class AccountActivationInvitation extends FoundationNotification
{
    public function __construct(public string $url, public string $business)
    {
        parent::__construct();
    }

    public function via(object $notifiable): array
    {
        return [SafeMailChannel::class];
    }

    public function shouldSend(object $notifiable, string $channel): bool
    {
        $activation = app(AccountActivationService::class)->inspect(basename($this->url));

        return $activation && $activation->user->email === $notifiable->routeNotificationFor('mail');
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->subject('Activa tu acceso a '.$this->business)->greeting('Bienvenido a ACERCA')
            ->line('Ya puedes definir tu contraseña para acceder a '.$this->business.'.')
            ->action('Activar mi cuenta', $this->url)
            ->line('Este enlace es personal y temporal. Si recibes una invitación nueva, utiliza la más reciente.')
            ->salutation('ACERCA');
    }
}
