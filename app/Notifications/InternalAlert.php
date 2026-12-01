<?php

namespace App\Notifications;

use App\Notifications\Channels\TelegramChannel;
use Illuminate\Notifications\AnonymousNotifiable;

class InternalAlert extends FoundationNotification
{
    public const TITLES = [
        'lead_created' => 'Nuevo lead',
        'payment_received' => 'Pago recibido',
        'payment_failed' => 'Pago rechazado',
        'subscription_expiring' => 'Suscripción próxima a vencer',
        'subscription_expired' => 'Suscripción vencida',
        'webhook_failed' => 'Webhook Mercado Pago requiere revisión',
    ];

    public function __construct(public string $event, public int $recordId, public ?int $organizationId = null)
    {
        parent::__construct();
    }

    public function via(object $notifiable): array
    {
        return $notifiable instanceof AnonymousNotifiable ? [TelegramChannel::class] : ['database'];
    }

    public function shouldSend(object $notifiable, string $channel): bool
    {
        return $channel === TelegramChannel::class || ($notifiable->is_super_admin && $notifiable->is_active);
    }

    public function toDatabase(object $notifiable): array
    {
        return ['event' => $this->event, 'title' => self::TITLES[$this->event], 'record_id' => $this->recordId, 'organization_id' => $this->organizationId];
    }

    public function toTelegram(object $notifiable): string
    {
        // Telegram receives no customer, payment, organization or record metadata.
        // The existing authenticated database notification retains its details.
        return "ACERCA · Hay una alerta interna pendiente.\nConsulta el panel administrativo.";
    }
}
