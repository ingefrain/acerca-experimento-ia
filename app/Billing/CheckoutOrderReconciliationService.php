<?php

namespace App\Billing;

use App\Models\BillingEvent;
use App\Models\BillingOperation;
use App\Models\Payment;
use App\Services\ManualPaymentApplicationService;
use App\Services\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CheckoutOrderReconciliationService
{
    private bool $accountVerified = false;

    public function __construct(
        private BillingGateway $gateway,
        private ProviderScope $scope,
        private ManualPaymentApplicationService $paymentApplication,
    ) {}

    public function reconcile(BillingOperation $operation): CheckoutOrderReconciliationResult
    {
        $this->validateMaterializedOperation($operation);
        $this->verifyAccountOnce();
        $remote = $this->gateway->getCheckoutOrder((string) $operation->provider_resource_id);

        return $this->reconcileRemote($remote, $operation, audit: true);
    }

    private function verifyAccountOnce(): void
    {
        if ($this->accountVerified) {
            return;
        }

        $this->scope->verifyAccount($this->gateway);
        $this->accountVerified = true;
    }

    public function reconcileRemote(
        array $remote,
        ?BillingOperation $expectedOperation = null,
        ?int $expectedOrganizationId = null,
        bool $audit = false,
    ): CheckoutOrderReconciliationResult {
        $id = $remote['id'] ?? null;
        if (! is_string($id) || $id === '') {
            throw new BillingFailure('remote_resource_mismatch');
        }
        $operation = $this->resolveOperation($remote);
        if ($expectedOperation && $operation->id !== $expectedOperation->id) {
            throw new BillingFailure('checkout_order_mismatch');
        }
        $this->validateOrder($remote, $operation, $expectedOrganizationId);

        $payment = $this->accreditedPayment($remote);
        $charge = $operation->charge;
        if (! $charge || $charge->organization_id !== $operation->organization_id) {
            throw new BillingFailure('checkout_charge_mismatch');
        }
        if (! $payment) {
            $result = new CheckoutOrderReconciliationResult(
                'not_accredited', $operation, $charge, null,
                (string) ($remote['status'] ?? ''), $this->text($remote['status_detail'] ?? null), null, null,
            );
            if ($audit) {
                $this->audit($result);
            }

            return $result;
        }

        $amount = $this->money($payment['paid_amount'] ?? $payment['confirmed_amount'] ?? $payment['amount'] ?? null);
        if (Money::cents($amount) !== (int) $operation->request_data['amount_cents']) {
            throw new BillingFailure('checkout_payment_amount_mismatch');
        }
        $providerPaymentId = $this->paymentId($payment);
        $existing = $this->scope->query(Payment::where('provider_payment_id', $providerPaymentId))->first();
        $paidAt = $this->paymentEffectiveDate($payment, $remote);
        $providerUpdatedAt = $payment['date_last_updated']
            ?? $payment['date_updated']
            ?? $remote['last_updated_date']
            ?? $paidAt;
        try {
            $applied = $this->paymentApplication->registerProviderAndApply($charge, [
                'amount' => $amount,
                'paid_at' => $this->date($paidAt)->toIso8601String(),
                'payment_method' => $this->paymentMethod($payment),
                'reference' => $providerPaymentId,
                'concept' => $charge->concept,
                'provider' => 'mercadopago',
                'provider_environment' => (string) $operation->provider_environment,
                'provider_account_id' => (string) $operation->provider_account_id,
                'provider_payment_id' => $providerPaymentId,
                'provider_status' => (string) $payment['status'],
                'provider_updated_at' => $this->date($providerUpdatedAt)->toIso8601String(),
            ]);
        } catch (ValidationException) {
            throw new BillingFailure('checkout_payment_application_failed');
        }

        $result = new CheckoutOrderReconciliationResult(
            $existing ? 'already_reconciled' : 'reconciled',
            $operation,
            $applied->charge,
            $applied->payment,
            (string) $remote['status'],
            $this->text($remote['status_detail'] ?? null),
            $providerPaymentId,
            (string) $payment['status'],
        );
        if ($audit) {
            $this->audit($result);
        }

        return $result;
    }

    private function validateMaterializedOperation(BillingOperation $operation): void
    {
        $this->validateCompletedOperation($operation);
        $provider = $operation->request_data['provider_result'] ?? null;
        if (! is_array($provider) || ($provider['id'] ?? null) !== $operation->provider_resource_id
            || ! is_string($provider['checkout_url'] ?? null)
            || filter_var($provider['checkout_url'], FILTER_VALIDATE_URL) === false) {
            throw new BillingFailure('checkout_result_invalid');
        }
    }

    private function validateCompletedOperation(BillingOperation $operation): void
    {
        $this->scope->assertModel($operation);
        if ($operation->kind !== BillingOperation::KIND_CREATE_CHECKOUT || $operation->status !== 'completed') {
            throw new BillingFailure('checkout_operation_not_materialized');
        }
        if (! is_string($operation->provider_resource_id) || $operation->provider_resource_id === '') {
            throw new BillingFailure('provider_resource_missing');
        }
    }

    private function resolveOperation(array $remote): BillingOperation
    {
        $reference = $remote['external_reference'] ?? '';
        if (! is_string($reference) || ! Str::isUuid($reference)) {
            throw new BillingFailure('unknown_checkout_reference');
        }
        $operation = $this->scope->query(BillingOperation::whereKey($reference))
            ->where('kind', BillingOperation::KIND_CREATE_CHECKOUT)->first();
        if (! $operation || ! $operation->organization_id || ! $operation->charge_id) {
            throw new BillingFailure('unknown_checkout_reference');
        }

        return $operation;
    }

    private function validateOrder(array $remote, BillingOperation $operation, ?int $expectedOrganizationId): void
    {
        $this->validateCompletedOperation($operation);
        if ($operation->provider_resource_id !== (string) ($remote['id'] ?? '')) {
            throw new BillingFailure('checkout_order_mismatch');
        }
        if ($expectedOrganizationId !== null && $expectedOrganizationId !== $operation->organization_id) {
            throw new BillingFailure('event_organization_mismatch');
        }
        $this->scope->organization($operation->organization_id);
        if ($operation->provider_environment !== config('mercadopago.environment')
            || (string) $operation->provider_account_id !== (string) config('mercadopago.account_id')) {
            throw new BillingFailure('provider_scope_mismatch');
        }
        if (filled($remote['provider_account_id'] ?? null)
            && (string) $remote['provider_account_id'] !== (string) $operation->provider_account_id) {
            throw new BillingFailure('provider_account_mismatch');
        }
        $this->scope->assertLiveMode($remote);
        if (Money::cents($this->money($remote['amount'] ?? null)) !== (int) $operation->request_data['amount_cents']
            || ($remote['currency'] ?? null) !== ($operation->request_data['currency'] ?? null)) {
            throw new BillingFailure('amount_or_currency_mismatch');
        }
    }

    private function accreditedPayment(array $remote): ?array
    {
        if (($remote['status'] ?? null) !== 'processed' || ($remote['status_detail'] ?? null) !== 'accredited') {
            return null;
        }
        $payments = collect($remote['transactions']['payments'] ?? [])->filter(fn (array $payment) => in_array($payment['status'] ?? null, ['approved', 'processed'], true)
            && ($payment['status_detail'] ?? null) === 'accredited')->values();
        if ($payments->count() > 1) {
            throw new BillingFailure('ambiguous_checkout_payments');
        }

        return $payments->first();
    }

    private function paymentId(array $payment): string
    {
        $id = $payment['id'] ?? $payment['transaction_id'] ?? null;
        if (! is_string($id) || ! preg_match('/\A[a-zA-Z0-9_-]{1,100}\z/', $id)) {
            throw new BillingFailure('provider_payment_id_missing');
        }

        return $id;
    }

    private function money(mixed $value): string
    {
        if (! is_scalar($value) || ! preg_match('/\A\d{1,10}(\.\d{1,2})?\z/', (string) $value)) {
            throw new BillingFailure('provider_amount_invalid');
        }
        $cents = Money::cents((string) $value);

        return intdiv($cents, 100).'.'.str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    private function paymentMethod(array $payment): string
    {
        return str_contains(strtolower((string) data_get($payment, 'payment_method.type', '')), 'card') ? 'card' : 'other';
    }

    private function paymentEffectiveDate(array $payment, array $remote): mixed
    {
        return $payment['date_approved']
            ?? $payment['date_last_updated']
            ?? $payment['date_updated']
            ?? $remote['last_updated_date']
            ?? $payment['date_created']
            ?? null;
    }

    private function date(mixed $value): CarbonImmutable
    {
        if (! is_string($value) || ! preg_match('/\A\d{4}-\d{2}-\d{2}T.+(?:Z|[+-]\d{2}:\d{2})\z/', $value)) {
            throw new BillingFailure('provider_date_missing');
        }

        return CarbonImmutable::parse($value)->utc();
    }

    private function text(mixed $value): ?string
    {
        return is_scalar($value) ? (string) $value : null;
    }

    private function audit(CheckoutOrderReconciliationResult $result): void
    {
        $identity = $result->providerPaymentId ?? 'none:'.$result->orderStatus.':'.($result->orderStatusDetail ?? '');
        BillingEvent::firstOrCreate([
            'deduplication_key' => hash('sha256', json_encode([
                $this->scope->attributes(), 'checkout_reconciliation', $result->operation->id, $identity,
            ])),
        ], $this->scope->attributes() + [
            'organization_id' => $result->operation->organization_id,
            'topic' => 'order',
            'action' => 'local.reconcile_checkout',
            'resource_id' => (string) $result->operation->provider_resource_id,
            'payload' => [
                'origin' => 'internal_reconciliation',
                'operation_id' => $result->operation->id,
                'charge_id' => $result->charge->id,
                'order_status' => $result->orderStatus,
                'status_detail' => $result->orderStatusDetail,
                'provider_payment_id' => $result->providerPaymentId,
                'result' => $result->outcome,
            ],
            'status' => 'processed',
            'attempts' => 1,
            'received_at' => now(),
            'available_at' => now(),
            'processed_at' => now(),
        ]);
    }
}
