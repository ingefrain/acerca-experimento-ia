<?php

namespace App\Services;

use App\Models\BillingOperation;
use App\Models\Charge;
use App\Models\ChargeAdjustment;
use App\Models\Subscription;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ChargeWaiverService
{
    public function __construct(private AgendaTransaction $transaction, private ContractualCoverageService $coverage) {}

    public function waive(Charge $charge, array $data, int $userId): ChargeAdjustment
    {
        return $this->transaction->run($charge->organization_id, function ($organization) use ($charge, $data, $userId) {
            $charge = Charge::whereKey($charge->id)->lockForUpdate()->firstOrFail();
            if ($charge->organization_id !== $organization->id) {
                throw ValidationException::withMessages(['charge' => 'El cargo no pertenece a esta organización.']);
            }

            $cents = Money::cents($data['amount']);
            $grantsCoverage = filter_var($data['grants_coverage'], FILTER_VALIDATE_BOOL);
            $existing = ChargeAdjustment::where('idempotency_key', $data['idempotency_key'])->first();
            if ($existing) {
                if ($existing->charge_id !== $charge->id || $existing->organization_id !== $organization->id
                    || $existing->amountCents() !== $cents || $existing->reason !== trim($data['reason'])
                    || $existing->grants_coverage !== $grantsCoverage) {
                    throw ValidationException::withMessages(['amount' => 'Esta solicitud ya se procesó con otros datos.']);
                }
                return $existing;
            }

            if ($charge->status === 'cancelled' || $cents <= 0 || $cents > $charge->balanceCents()) {
                throw ValidationException::withMessages(['amount' => 'La condonación debe ser positiva y no superar el saldo pendiente.']);
            }
            if ($charge->billingOperations()->activeCheckout()->exists()) {
                throw ValidationException::withMessages(['charge' => 'El cargo tiene una operación de pago pendiente o incierta; resuélvela antes de condonar.']);
            }

            $subscription = null;
            if ($grantsCoverage) {
                if ($charge->kind !== 'subscription' || ! $charge->subscription_id || $cents !== $charge->balanceCents()
                    || $charge->period_start || $charge->period_end || filled($charge->provider)
                    || filled($charge->provider_environment) || filled($charge->provider_account_id)
                    || filled($charge->provider_invoice_id)) {
                    throw ValidationException::withMessages(['grants_coverage' => 'Sólo se puede conceder cobertura al condonar íntegramente una renovación contractual manual vigente.']);
                }
                $subscription = Subscription::whereKey($charge->subscription_id)->lockForUpdate()->firstOrFail();
                if (! $subscription->is_current || $subscription->organization_id !== $organization->id
                    || $subscription->billing_mode !== 'manual' || $subscription->is_free_trial || $subscription->trial_subscription_id
                    || $subscription->status === 'suspended' || Money::cents($charge->amount) !== $charge->contractualCents($subscription)
                    || $charge->currency !== $subscription->currency) {
                    throw ValidationException::withMessages(['grants_coverage' => 'La suscripción no cumple las condiciones para conceder cobertura.']);
                }
            }

            $adjustment = $charge->adjustments()->create([
                'organization_id' => $organization->id, 'created_by' => $userId, 'kind' => ChargeAdjustment::KIND_WAIVER,
                'amount' => number_format($cents / 100, 2, '.', ''), 'currency' => $charge->currency,
                'reason' => trim($data['reason']), 'grants_coverage' => $grantsCoverage,
                'idempotency_key' => $data['idempotency_key'],
            ]);
            $charge->refresh()->load(['payments', 'adjustments']);
            if ($charge->balanceCents() === 0) {
                $charge->update(['status' => 'paid']);
            }

            if ($grantsCoverage) {
                $paymentDate = now('UTC')->toImmutable();
                $this->coverage->apply($subscription, $charge->fresh()->load(['payments', 'adjustments']), $paymentDate, userId: $userId);
            }

            return $adjustment;
        });
    }
}
