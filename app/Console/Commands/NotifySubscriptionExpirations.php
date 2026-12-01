<?php

namespace App\Console\Commands;

use App\Models\Organization;
use App\Services\BillingLifecycleNotifications;
use App\Services\NotificationDispatcher;
use App\Services\SubscriptionStatusService;
use Illuminate\Console\Command;

class NotifySubscriptionExpirations extends Command
{
    protected $signature = 'notifications:subscriptions';

    protected $description = 'Genera avisos idempotentes del ciclo de suscripción sin modificar contratos ni cobros';

    public function handle(NotificationDispatcher $notifications, SubscriptionStatusService $status, BillingLifecycleNotifications $lifecycle): int
    {
        $sent = 0;
        Organization::withoutGlobalScope('tenant')->with('currentSubscription')->where('is_active', true)
            ->whereHas('currentSubscription', fn ($query) => $query
                ->whereNotIn('status', ['suspended', 'cancelled'])->where('cancel_at_period_end', false)
                ->where(fn ($dates) => $dates->where('paid_through', '<=', now())
                    ->orWhere('trial_ends_at', '<=', now()->addDays(3))->orWhere('renews_at', '<=', now()->addDays(7))))
            ->chunkById(100, function ($organizations) use ($notifications, $status, $lifecycle, &$sent) {
                $organizations->each(function (Organization $organization) use ($notifications, $status, $lifecycle, &$sent) {
                    $sent += $lifecycle->scan($organization);
                    $subscription = $organization->currentSubscription;
                    if (! $subscription || ! $subscription->starts_at || $subscription->starts_at->isFuture()
                        || in_array($subscription->status, ['suspended', 'cancelled'], true)) {
                        return;
                    }
                    $date = $subscription->billing_mode === 'automatic'
                        ? ($subscription->paid_through ?? $subscription->trial_ends_at)
                        : collect([$subscription->renews_at, $subscription->ends_at])->filter()->sort()->first();
                    $state = $status->status($organization);
                    $event = in_array($state, ['expired', 'past_due'], true) ? 'subscription_expired'
                        : ($date && $date->between(now(), now()->addDays(7)) ? 'subscription_expiring' : null);
                    if ($event) {
                        $notifications->internal($event, $subscription->id, $organization->id, $subscription->id.'|'.$date?->toIso8601String());
                    }
                });
            });
        $this->info('Revisión de avisos completada. Comunicaciones reclamadas: '.$sent.'.');

        return self::SUCCESS;
    }
}
