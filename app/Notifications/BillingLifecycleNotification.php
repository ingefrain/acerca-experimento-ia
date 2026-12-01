<?php

namespace App\Notifications;

use App\Models\User;
use App\Notifications\Channels\SafeMailChannel;
use Illuminate\Notifications\Messages\MailMessage;

class BillingLifecycleNotification extends FoundationNotification
{
    public function __construct(
        public string $milestone,
        public int $organizationId,
        public int $subscriptionId,
        public array $content,
    ) {
        parent::__construct();
    }

    public function via(object $notifiable): array
    {
        return [SafeMailChannel::class];
    }

    public function shouldSend(object $notifiable, string $channel): bool
    {
        return $notifiable instanceof User && $notifiable->is_active && filled($notifiable->email)
            && $notifiable->organizations()->withoutGlobalScope('tenant')->whereKey($this->organizationId)
                ->wherePivot('is_active', true)->wherePivot('role', 'organization_admin')->exists();
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)->subject($this->content['subject'])->greeting('Hola, '.$notifiable->name.'.')
            ->line($this->content['intro']);
        foreach ($this->content['lines'] as $line) {
            $mail->line($line);
        }

        return $mail->action('Consultar mi plan', route('admin.subscription'))
            ->line('Si necesitas ayuda, responde a este correo o contacta al equipo de ACERCA.');
    }
}
