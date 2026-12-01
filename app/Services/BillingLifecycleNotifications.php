<?php

namespace App\Services;

use App\Models\Charge;
use App\Models\Organization;
use App\Models\Subscription;
use App\Models\User;
use App\Notifications\BillingLifecycleNotification;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;
use Throwable;

class BillingLifecycleNotifications
{
    public function __construct(
        private ChargeSummaryQuery $charges,
        private NotificationDispatcher $dispatcher,
        private SubscriptionStatusService $statuses,
    ) {}

    public function scan(Organization $organization): int
    {
        $organization->loadMissing('currentSubscription');
        $subscription = $organization->currentSubscription;
        if (! $subscription || ! $organization->is_active || $subscription->cancel_at_period_end
            || in_array($subscription->status, ['suspended', 'cancelled'], true)) {
            return 0;
        }
        $status = $this->statuses->status($organization);
        if ($status === 'trial') {
            $threshold = $subscription->trial_ends_at?->subDays(3);

            return $threshold?->lte(now()) ? $this->dispatch($organization, $subscription, 'trial_ending', $subscription->trial_ends_at) : 0;
        }
        if ($subscription->status === 'trial' && $status === 'expired') {
            return $this->dispatch($organization, $subscription, 'trial_expired', $subscription->trial_ends_at ?? $subscription->renews_at);
        }
        if (! $subscription->paid_through || ! $subscription->grace_ends_at) {
            return 0;
        }
        if ($status === 'expired') {
            return $this->dispatch($organization, $subscription, 'expired', $subscription->paid_through);
        }
        if ($status !== 'past_due') {
            return 0;
        }

        $sent = $this->dispatch($organization, $subscription, 'past_due', $subscription->paid_through);
        $midpoint = $subscription->paid_through->addSeconds((int) floor($subscription->paid_through->diffInSeconds($subscription->grace_ends_at) / 2));
        if ($midpoint->lte(now())) {
            $sent += $this->dispatch($organization, $subscription, 'grace_midpoint', $subscription->paid_through);
        }
        if ($subscription->grace_ends_at->subDay()->lte(now()) && $subscription->grace_ends_at->isFuture()) {
            $sent += $this->dispatch($organization, $subscription, 'last_warning', $subscription->paid_through);
        }

        return $sent;
    }

    public function reactivated(Subscription $subscription, Charge $charge): int
    {
        $subscription->loadMissing('organization');
        if (! $subscription->is_current || $this->statuses->status($subscription->organization) !== 'active'
            || ! $charge->period_start || ! $charge->period_end) {
            return 0;
        }

        return $this->dispatch($subscription->organization, $subscription, 'reactivated', $charge->period_start, $charge);
    }

    private function dispatch(Organization $organization, Subscription $subscription, string $milestone, $cycle, ?Charge $reactivationCharge = null): int
    {
        if (! $this->dispatcher->canDeliverEmail()) {
            return 0;
        }
        $recipients = $organization->users()->withoutGlobalScope('tenant')->where('users.is_active', true)
            ->whereNotNull('users.email')->wherePivot('is_active', true)->wherePivot('role', 'organization_admin')->get();
        $content = $this->content($organization, $subscription, $milestone, $reactivationCharge);
        $sent = 0;
        foreach ($recipients as $recipient) {
            $key = implode('|', ['billing-lifecycle-v1', $organization->id, $subscription->id, $this->iso($cycle), $milestone, $recipient->id]);
            $id = Uuid::uuid5(Uuid::NAMESPACE_URL, $key)->toString();
            try {
                $claimed = DB::transaction(function () use ($id, $recipient, $organization, $subscription, $milestone, $cycle, $content) {
                    $inserted = DB::table('notifications')->insertOrIgnore([
                        'id' => $id, 'type' => BillingLifecycleNotification::class,
                        'notifiable_type' => User::class, 'notifiable_id' => $recipient->id,
                        'data' => json_encode(['event' => 'billing_lifecycle', 'milestone' => $milestone,
                            'organization_id' => $organization->id, 'subscription_id' => $subscription->id, 'cycle' => $this->iso($cycle)], JSON_THROW_ON_ERROR),
                        'read_at' => null, 'created_at' => now(), 'updated_at' => now(),
                    ]);
                    if ($inserted !== 1) {
                        return false;
                    }
                    $recipient->notify(new BillingLifecycleNotification($milestone, $organization->id, $subscription->id, $content));

                    return true;
                });
                $sent += $claimed ? 1 : 0;
            } catch (Throwable) {
                report(new \RuntimeException('billing_lifecycle_notification_dispatch_failed'));
            }
        }

        return $sent;
    }

    private function content(Organization $organization, Subscription $subscription, string $milestone, ?Charge $reactivationCharge): array
    {
        $balance = $this->balance($organization, $subscription);
        $deadline = $this->date($subscription->grace_ends_at);
        $coverage = $this->date($subscription->paid_through);
        $remaining = $subscription->grace_ends_at
            ? max(0, (int) now(config('acerca.timezone'))->startOfDay()->diffInDays($subscription->grace_ends_at->setTimezone(config('acerca.timezone'))->startOfDay(), false)) : 0;
        $balanceLine = 'Saldo pendiente: '.Money::format($balance['cents']).'.';
        if ($balance['partial_contract']) {
            $balanceLine .= ' La cobertura se actualizará cuando el cargo contractual quede completamente pagado.';
        }

        return match ($milestone) {
            'past_due' => ['subject' => 'Tu renovación de ACERCA está pendiente', 'intro' => 'Tu periodo pagado terminó el '.$coverage.'.',
                'lines' => ['Tus servicios continúan activos durante el periodo de gracia, hasta el '.$deadline.'.', $balanceLine]],
            'grace_midpoint' => ['subject' => 'Recordatorio de renovación de ACERCA', 'intro' => 'Tu periodo de gracia continúa.',
                'lines' => ['Fecha límite: '.$deadline.'. Días restantes: '.$remaining.'.', $balanceLine, 'Tus servicios siguen disponibles por ahora.']],
            'last_warning' => ['subject' => 'Tus servicios de ACERCA se pausarán próximamente',
                'intro' => 'Tus servicios públicos se pausarán el '.$deadline.' si no se registra la renovación.',
                'lines' => [$balanceLine, 'Tu cuenta y tus datos permanecerán disponibles y podrás reactivar posteriormente.']],
            'expired' => ['subject' => 'Tus servicios públicos de ACERCA están temporalmente pausados',
                'intro' => 'Tus servicios públicos se pausaron temporalmente.',
                'lines' => [$balanceLine, 'Tu cuenta continúa accesible, tus datos permanecen intactos y puedes reactivar al registrar un nuevo periodo pagado.']],
            'reactivated' => ['subject' => 'Tu servicio de ACERCA está activo nuevamente', 'intro' => 'Tu servicio está activo nuevamente.',
                'lines' => ['Nueva cobertura: '.$this->date($reactivationCharge?->period_start).' → '.$this->date($reactivationCharge?->period_end).'.',
                    'Servicio activo hasta: '.$this->date($subscription->paid_through).'.', 'Saldo pendiente total: '.Money::format($balance['total_cents']).'.']],
            'trial_ending' => ['subject' => 'Tu periodo de prueba de ACERCA está por terminar', 'intro' => 'Tu periodo de prueba termina el '.$this->date($subscription->trial_ends_at).'.',
                'lines' => ['Para continuar usando los servicios después de esa fecha será necesario activar un periodo pagado.']],
            'trial_expired' => ['subject' => 'Tu periodo de prueba de ACERCA terminó', 'intro' => 'Tu periodo de prueba ha terminado.',
                'lines' => ['Tu cuenta y tus datos permanecen disponibles. Contacta a ACERCA para activar un periodo pagado.']],
        };
    }

    private function balance(Organization $organization, Subscription $subscription): array
    {
        $query = $this->charges->query()->where('charges.organization_id', $organization->id);
        $total = DB::query()->fromSub((clone $query)->toBase(), 'lifecycle_charges')->sum('balance_amount');
        $totalCents = Money::cents(number_format((float) $total, 2, '.', ''));
        $contract = (clone $query)->where('charges.subscription_id', $subscription->id)->where('charges.kind', 'subscription')
            ->where('charges.status', '!=', 'cancelled')->whereRaw('charges.amount > COALESCE(receipts.paid_amount, 0) + COALESCE(waivers.adjusted_amount, 0)')
            ->latest('charges.id')->first();

        return ['cents' => $contract?->balanceCents() ?? $totalCents,
            'total_cents' => $totalCents,
            'partial_contract' => $contract && $contract->paidCents() > 0];
    }

    private function date($date): string
    {
        return $date ? CarbonImmutable::parse($date)->setTimezone(config('acerca.timezone'))->locale('es')->translatedFormat('j F Y, H:i') : 'fecha por confirmar';
    }

    private function iso($date): string
    {
        return $date ? CarbonImmutable::parse($date)->utc()->toIso8601String() : 'without-cycle-date';
    }
}
