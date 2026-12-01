<?php
namespace App\Notifications;
use App\Models\Lead;
use App\Models\Organization;
use App\Notifications\Channels\SafeMailChannel;
use Illuminate\Notifications\Messages\MailMessage;
class LeadCreatedForBusiness extends FoundationNotification
{
    public function __construct(public int $leadId, public int $organizationId) { parent::__construct(); }
    public function via(object $notifiable): array { return [SafeMailChannel::class]; }
    public function shouldSend(object $notifiable, string $channel): bool {
        return Organization::withoutGlobalScope('tenant')->whereKey($this->organizationId)->where('is_active', true)
            ->where('email', $notifiable->routeNotificationFor('mail'))->exists()
            && Lead::withoutGlobalScope('tenant')->whereKey($this->leadId)->where('organization_id', $this->organizationId)->exists();
    }
    public function toMail(object $notifiable): MailMessage {
        $lead = Lead::withoutGlobalScope('tenant')->whereKey($this->leadId)->where('organization_id', $this->organizationId)->firstOrFail();
        return (new MailMessage)->subject('Nueva solicitud de información · ACERCA')->greeting('Tienes una nueva consulta')
            ->line($lead->resource_name ? 'Recurso consultado: '.$lead->resource_name : 'Consulta los detalles en tu panel.')
            ->action('Ver solicitud', route('admin.leads.show', $lead))->salutation('ACERCA');
    }
}
