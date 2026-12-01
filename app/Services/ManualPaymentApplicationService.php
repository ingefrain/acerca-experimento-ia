<?php

namespace App\Services;

use App\Models\Charge;
use App\Models\Payment;
use App\Models\Subscription;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

class ManualPaymentApplicationService
{
    public function __construct(
        private AgendaTransaction $transaction,
        private ContractualCoverageService $coverage,
        private NotificationDispatcher $notifications,
    ) {}

    public function registerAndApply(Charge $charge, array $data, int $userId): ManualPaymentResult
    {
        return $this->apply($charge, $data, $userId, []);
    }

    public function registerProviderAndApply(Charge $charge, array $data): ManualPaymentResult
    {
        foreach (['provider', 'provider_environment', 'provider_account_id', 'provider_payment_id', 'provider_status', 'provider_updated_at'] as $field) {
            if (! is_string($data[$field] ?? null) || $data[$field] === '') {
                throw ValidationException::withMessages(['payment' => 'El pago remoto verificado está incompleto.']);
            }
        }
        $key = hash('sha256', implode(':', [$data['provider'], $data['provider_environment'], $data['provider_account_id'], $data['provider_payment_id']]));
        $data['idempotency_key'] = $this->uuidFromHash($key);

        return $this->apply($charge, $data, null, [
            'origin' => 'provider', 'provider' => $data['provider'],
            'provider_environment' => $data['provider_environment'], 'provider_account_id' => $data['provider_account_id'],
            'provider_payment_id' => $data['provider_payment_id'], 'provider_status' => $data['provider_status'],
            'provider_updated_at' => $this->date($data['provider_updated_at']),
        ]);
    }

    private function apply(Charge $charge, array $data, ?int $userId, array $provider): ManualPaymentResult
    {
        return $this->transaction->run($charge->organization_id, function ($organization) use ($charge, $data, $userId, $provider) {
            PermanentDemo::assertBillable($organization->id);
            $charge = Charge::whereKey($charge->id)->lockForUpdate()->firstOrFail();
            if ($charge->organization_id !== $organization->id) {
                throw ValidationException::withMessages(['charge' => 'El cargo no pertenece a la organización indicada.']);
            }
            $subscription = $charge->subscription_id
                ? Subscription::whereKey($charge->subscription_id)->lockForUpdate()->firstOrFail() : null;

            $existing = Payment::where('idempotency_key', $data['idempotency_key'])->first();
            if ($existing) {
                if ($existing->charge_id !== $charge->id || Money::cents($existing->amount) !== Money::cents($data['amount'])
                    || ($provider && $existing->provider_payment_id !== $provider['provider_payment_id'])) {
                    throw ValidationException::withMessages(['amount' => 'Este comprobante ya se registró con otros datos.']);
                }

                return $this->result($existing, $charge->fresh()->load(['payments', 'adjustments']));
            }
            if (! $provider && $charge->billingOperations()->activeCheckout()->exists()) {
                throw ValidationException::withMessages(['charge' => 'El cargo tiene un pago en línea pendiente o incierto; resuélvelo antes de registrar un pago manual.']);
            }
            $this->validateCharge($charge, $subscription);

            $charge->load(['payments', 'adjustments']);
            $cents = Money::cents($data['amount']);
            if ($cents <= 0 || $cents > $charge->balanceCents() || $charge->status === 'cancelled') {
                throw ValidationException::withMessages(['amount' => 'El pago debe ser positivo y no superar el saldo del cargo.']);
            }
            $payment = $charge->payments()->create($provider + [
                'organization_id' => $charge->organization_id, 'subscription_id' => $charge->subscription_id,
                'amount' => $data['amount'], 'currency' => $charge->currency, 'paid_at' => $this->date($data['paid_at']),
                'payment_method' => $data['payment_method'], 'reference' => $data['reference'] ?? null,
                'concept' => $data['concept'], 'notes' => $data['notes'] ?? null, 'created_by' => $userId,
                'idempotency_key' => $data['idempotency_key'],
            ]);
            $charge->refresh()->load(['payments', 'adjustments']);
            if ($charge->balanceCents() > 0) {
                return $this->result($payment, $charge);
            }

            $charge->update(['status' => 'paid']);
            $coverage = null;
            if ($charge->kind === 'subscription' && ! $charge->period_start && ! $charge->period_end) {
                $coverage = $subscription->trial_subscription_id && ! $subscription->paid_through
                    ? app(FreeTrial::class)->confirm($subscription, $charge, $payment->paid_at)
                    : $this->coverage->apply($subscription, $charge, $payment->paid_at, userId: $payment->created_by);
                if ($coverage->reactivated) {
                    $subscriptionId = $subscription->id;
                    $chargeId = $charge->id;
                    $this->notifications->afterCommit(function () use ($subscriptionId, $chargeId) {
                        app(BillingLifecycleNotifications::class)->reactivated(
                            Subscription::withoutGlobalScope('tenant')->findOrFail($subscriptionId),
                            Charge::withoutGlobalScope('tenant')->findOrFail($chargeId),
                        );
                    });
                }
            }

            return $this->result($payment, $charge->fresh()->load(['payments', 'adjustments']), $coverage);
        });
    }

    private function uuidFromHash(string $hash): string
    {
        $hex = substr($hash, 0, 32);
        $hex[12] = '5';
        $hex[16] = dechex((hexdec($hex[16]) & 3) | 8);

        return substr($hex, 0, 8).'-'.substr($hex, 8, 4).'-'.substr($hex, 12, 4).'-'.substr($hex, 16, 4).'-'.substr($hex, 20, 12);
    }

    private function validateCharge(Charge $charge, ?Subscription $subscription): void
    {
        if ($charge->status === 'cancelled') {
            throw ValidationException::withMessages(['amount' => 'El pago debe ser positivo y no superar el saldo del cargo.']);
        }
        if ($subscription && $subscription->organization_id !== $charge->organization_id) {
            throw ValidationException::withMessages(['charge' => 'El cargo y la suscripción pertenecen a organizaciones distintas.']);
        }
        if ($charge->kind !== 'subscription') {
            return;
        }
        if (! $subscription || (! $subscription->is_current && ! $this->isTrialConversion($subscription)) || $subscription->billing_mode !== 'manual') {
            throw ValidationException::withMessages(['charge' => 'El cargo contractual requiere la suscripción manual vigente de la organización.']);
        }
        if (($charge->period_start === null) !== ($charge->period_end === null)) {
            throw ValidationException::withMessages(['charge' => 'El periodo contractual del cargo está incompleto.']);
        }
        if ($charge->currency !== $subscription->currency || Money::cents($charge->amount) !== $charge->contractualCents($subscription)) {
            throw ValidationException::withMessages(['charge' => 'El cargo contractual no coincide con el importe y moneda de la suscripción.']);
        }
    }

    private function isTrialConversion(Subscription $subscription): bool
    {
        $trial = Subscription::whereKey($subscription->trial_subscription_id)->first();
        return $trial && $trial->is_free_trial && $trial->is_current && ! $subscription->paid_through
            && $trial->organization_id === $subscription->organization_id;
    }

    private function result(Payment $payment, Charge $charge, ?ContractualCoverageResult $coverage = null): ManualPaymentResult
    {
        return new ManualPaymentResult($payment, $charge, $charge->balanceCents(), $charge->kind === 'subscription', $charge->period_end, $coverage);
    }

    private function date(string $date): CarbonImmutable
    {
        return CarbonImmutable::parse($date, config('acerca.timezone'))->utc();
    }
}
