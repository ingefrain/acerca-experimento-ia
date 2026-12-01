<?php

namespace App\Services;

use App\Billing\BillingFailure;
use App\Billing\BillingOperations;
use App\Models\Subscription;
use App\Models\SubscriptionStateChange;
use Illuminate\Validation\ValidationException;

class SubscriptionCancellationService
{
    public function cancel(Subscription $subscription): void
    {
        PermanentDemo::assertBillable($subscription->organization_id);
        if ($subscription->is_free_trial) {
            throw ValidationException::withMessages(['cancellation' => 'La prueba termina automáticamente sin cobros al cumplir sus 30 días.']);
        }
        abort_unless($subscription->is_current, 422, 'Sólo se puede cancelar la suscripción vigente.');
        if ($subscription->billing_mode === 'automatic') {
            try {
                $operation = app(BillingOperations::class)->cancel($subscription);
                if ($operation->status !== 'completed') {
                    throw ValidationException::withMessages(['cancellation' => 'La cancelación está pendiente de confirmación del proveedor. Contacta a ACERCA.']);
                }
            } catch (BillingFailure $error) {
                throw ValidationException::withMessages(['cancellation' => 'No se confirmó la cancelación con el proveedor. Contacta a ACERCA para revisarla.']);
            }

            return;
        }
        app(AgendaTransaction::class)->run($subscription->organization_id, function () use ($subscription) {
            $subscription->refresh();
            abort_unless($subscription->is_current, 422);
            if ($subscription->cancel_at_period_end) {
                return;
            }
            // Manual contracts use the recorded renewal boundary; never infer payment from a charge.
            $end = $subscription->paid_through ?? $subscription->ends_at ?? $subscription->renews_at;
            if (! $end) {
                throw ValidationException::withMessages(['cancellation' => 'ACERCA debe confirmar el fin del periodo contratado antes de programar la cancelación.']);
            }
            $status = in_array($subscription->status, ['suspended', 'expired'], true) ? $subscription->status : 'cancelled';
            $before = SubscriptionStateChange::snapshot($subscription);
            $subscription->update(['cancel_requested_at' => now(), 'cancel_at_period_end' => true,
                'ends_at' => $end, 'status' => $status, 'cancelled_at' => now()]);
            if ($before['status'] !== $status) {
                SubscriptionStateChange::create(['organization_id' => $subscription->organization_id, 'subscription_id' => $subscription->id,
                    'user_id' => auth()->id(), 'from_status' => $before['status'], 'to_status' => $status,
                    'metadata' => SubscriptionStateChange::evidence('cancellation_requested', 'Cancelación al término del periodo contratado',
                        ['type' => 'subscription', 'id' => $subscription->id], $before, SubscriptionStateChange::snapshot($subscription), $subscription->starts_at, $end)]);
            }
        });
    }
}
