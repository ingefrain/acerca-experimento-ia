<?php

namespace App\Notifications;

use App\Notifications\Channels\SafeMailChannel;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Password;

class AccountPasswordReset extends FoundationNotification
{
    public function __construct(public string $token)
    {
        parent::__construct();
    }

    public function via(object $notifiable): array
    {
        return [SafeMailChannel::class];
    }

    public function shouldSend(object $notifiable, string $channel): bool
    {
        $notifiable->refresh();

        return $notifiable->is_active && ! $notifiable->activation_pending && Password::tokenExists($notifiable, $this->token);
    }

    public function toMail(object $notifiable): MailMessage
    {
        $url = (new ResetPassword($this->token))->toMail($notifiable)->actionUrl;

        return (new MailMessage)->subject('Restablece tu contraseña de ACERCA')->greeting('Hola')
            ->line('Recibimos una solicitud para restablecer tu contraseña.')
            ->action('Restablecer contraseña', $url)
            ->line('Este enlace vence en '.config('auth.passwords.users.expire').' minutos y sólo puede utilizarse una vez.')
            ->line('Si no solicitaste este cambio, puedes ignorar este correo.')->salutation('ACERCA');
    }
}
