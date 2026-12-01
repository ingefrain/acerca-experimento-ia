<?php

namespace App\Notifications;

use App\Models\SupportRequest;
use App\Notifications\Channels\SafeMailChannel;
use Illuminate\Notifications\Messages\MailMessage;

class SupportRequestReceived extends FoundationNotification
{
    public function __construct(public int $supportId, public bool $acknowledgement = false)
    {
        parent::__construct();
    }

    public function via(object $notifiable): array
    {
        return [SafeMailChannel::class];
    }

    public function shouldSend(object $notifiable, string $channel): bool
    {
        $support = SupportRequest::withoutGlobalScopes()->find($this->supportId);
        if (! $support) {
            return false;
        }
        if (! $this->acknowledgement) {
            return true;
        }

        return $support->user?->is_active && $support->contact_email === $support->user->email
            && $support->user->organizations()->whereKey($support->organization_id)->wherePivot('is_active', true)->exists();
    }

    public function toMail(object $notifiable): MailMessage
    {
        $support = SupportRequest::withoutGlobalScopes()->findOrFail($this->supportId);

        // Resolve saved data at delivery time; keep the description out of email.
        $mail = (new MailMessage)->subject(($this->acknowledgement ? 'Recibimos tu solicitud' : 'Nueva solicitud de soporte').' · '.$support->folio)
            ->greeting('Hola')->line($this->acknowledgement ? 'Tu solicitud quedó guardada en ACERCA.' : 'Hay una nueva solicitud de soporte para revisar en el panel.')
            ->line('Folio: '.$support->folio);

        if (! $this->acknowledgement) {
            // Markdown mail must treat customer text as literal text, not links or HTML.
            $literal = static fn (string $text): string => preg_replace(
                '/([\\\\`*_{}\[\]()#+.!|~-])/', '\\\\$1', $text
            );
            $mail->line('Organización: '.$literal($support->organization->name))
                ->line('Tipo: '.SupportRequest::TYPES[$support->type])
                ->line('Área: '.SupportRequest::AREAS[$support->area])
                ->line('Asunto: '.$literal($support->subject));
        }

        return $mail->action('Ver solicitud', route('admin.support.show', $support->folio));
    }
}
