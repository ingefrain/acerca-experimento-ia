<?php

namespace App\Services;

use App\Models\Organization;
use App\Models\Subscription;

class SubscriptionStatusService
{
    public function current(Organization $organization): ?Subscription
    {
        return $organization->currentSubscription;
    }

    public function status(Organization $organization): string
    {
        $subscription = $this->current($organization);
        if (! $subscription) {
            return 'missing';
        }
        if ($subscription->is_free_trial) {
            return $subscription->trial_ends_at?->isFuture() ? 'trial' : 'expired';
        }
        if ($subscription->status === 'suspended') {
            return 'suspended';
        }
        if ($subscription->starts_at->isFuture()) {
            return 'scheduled';
        }
        if ($subscription->status === 'cancelled' || $subscription->cancel_at_period_end) {
            $end = $subscription->paid_through ?? $subscription->ends_at ?? $subscription->trial_ends_at;

            return $end?->isFuture() ? 'active' : 'cancelled';
        }
        if ($subscription->paid_through?->isFuture()) {
            return 'active';
        }
        if ($subscription->trial_ends_at?->isFuture()) {
            return 'trial';
        }
        if ($subscription->grace_ends_at?->isFuture()) {
            return 'past_due';
        }
        if ($subscription->paid_through || $subscription->grace_ends_at || $subscription->billing_mode === 'automatic') {
            return 'expired';
        }
        if ($subscription->status === 'expired' || $subscription->ends_at?->isPast()) {
            return 'expired';
        }
        if ($subscription->renews_at?->isPast()) {
            return $subscription->status === 'trial' ? 'expired' : 'past_due';
        }

        return $subscription->status;
    }

    public function canWrite(Organization $organization): bool
    {
        return in_array($this->status($organization), ['active', 'trial', 'past_due'], true);
    }

    public function canUsePublicServices(Organization $organization): bool
    {
        if (! $organization->is_active) {
            return false;
        }

        // Preserve legacy organizations that never had a contract, not expired historical coverage.
        $status = $this->status($organization);
        return in_array($status, ['active', 'trial', 'past_due'], true)
            || ($status === 'missing' && ! $organization->subscriptions()->exists());
    }

    public function canUseSolution(Organization $organization, string $slug): bool
    {
        if ($slug === 'product-sheets') {
            return $organization->is_active && $this->canWrite($organization)
                && app(ProductSheetCapacity::class)->summary($organization)['capacity'] !== null;
        }
        if (! $this->canUsePublicServices($organization)) {
            return false;
        }
        if (! $this->current($organization)) {
            return true;
        } // Preserve legacy organizations only.
        $solutions = app(OnboardingProgressService::class)->contractedSolutions($organization);

        return array_key_exists($slug, $solutions);
    }

    public function canResolveSmartLinks(Organization $organization): bool
    {
        return $this->canUseSolution($organization, 'smart-links') || $this->canUseSolution($organization, 'reviews');
    }

    public function canAcceptBookings(Organization $organization): bool
    {
        return $this->canUseSolution($organization, 'appointments');
    }

    public function canAcceptLeads(Organization $organization): bool
    {
        return $this->canUseSolution($organization, 'leads') || $this->canUseSolution($organization, 'product-sheets');
    }

    public function dueSoon(Organization $organization): bool
    {
        $subscription = $this->current($organization);
        if (! $subscription || ! $this->canWrite($organization)) {
            return false;
        }
        $date = $subscription->renews_at;
        if ($subscription->ends_at && (! $date || $subscription->ends_at->lt($date))) {
            $date = $subscription->ends_at;
        }

        return $date && $date->gte(now()) && $date->lte(now()->addDays(7));
    }

    public function message(Organization $organization): ?string
    {
        if (! $organization->is_active) {
            return 'Tu negocio está inactivo. Contacta a ACERCA para reactivarlo. El portal es de sólo lectura.';
        }
        $subscription = $this->current($organization);
        if ($subscription?->is_free_trial && ! $subscription->trial_ends_at?->isFuture()) {
            return 'Tu prueba gratuita terminó. Tus datos se conservan. Elige un plan en Mi plan o solicita asistencia comercial; no se realizarán cobros automáticos.';
        }
        $date = $this->status($organization) === 'past_due' ? $subscription?->renews_at : ($subscription?->ends_at ?? $subscription?->renews_at);
        $formatted = $date?->setTimezone(config('acerca.timezone'))->format('d/m/Y');

        return match ($this->status($organization)) {
            'missing' => 'No tienes una suscripción asignada. Contacta a ACERCA. Acceso de sólo lectura.',
            'scheduled' => 'Tu suscripción todavía no inicia. Acceso de sólo lectura.',
            'past_due' => 'Tu renovación está vencida'.($formatted ? ' desde '.$formatted : '').'. Puedes continuar operando; contacta a ACERCA para regularizarla.',
            'expired' => 'Tu suscripción venció'.($formatted ? ' el '.$formatted : '').'. Tus datos siguen seguros y puedes consultarlos. Las funciones de edición están deshabilitadas. Contacta a ACERCA para reactivarla.',
            'suspended' => 'Tu suscripción está suspendida. Contacta a ACERCA para reactivar tu acceso.',
            'cancelled' => 'Tu suscripción terminó. Contacta a ACERCA para reactivarla. Acceso de sólo lectura.',
            default => $this->dueSoon($organization) ? 'Tu suscripción está próxima a vencer. Revisa tu plan y contacta a ACERCA.' : null,
        };
    }
}
