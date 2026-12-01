<?php

namespace App\Billing;

use App\Models\BillingOperation;
use App\Models\BillingPlanVersion;
use App\Models\Charge;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Services\AgendaTransaction;
use App\Services\CommercialTerms;
use App\Services\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class BillingOperations
{
    public function __construct(
        private BillingGateway $gateway,
        private ProviderScope $scope,
        private AgendaTransaction $transaction,
        private MercadoPagoPreapprovalPayloadDiagnostic $preapprovalDiagnostic,
    ) {}

    public function syncPlan(Plan $plan, bool $trial = false): BillingOperation
    {
        app(\App\Services\SitePolicy::class)->assertPaymentMutationAllowed();
        if ($plan->slug === \App\Services\FreeTrial::PLAN) throw new BillingFailure('free_trial_is_not_an_automatic_plan');
        $this->backUrl();
        $this->scope->verifyAccount($this->gateway);
        $operation = DB::transaction(function () use ($plan, $trial) {
            $plan = Plan::whereKey($plan->id)->lockForUpdate()->firstOrFail();
            if (! $plan->is_active || ! in_array($plan->billing_interval, ['monthly', 'yearly'], true) || $plan->currency !== 'MXN' || Money::cents($plan->price) <= 0) {
                throw new BillingFailure('plan_not_supported');
            }
            $terms = ['plan_id' => $plan->id, 'amount' => $plan->price, 'currency' => $plan->currency,
                'billing_interval' => $plan->billing_interval, 'trial_days' => $trial ? config('mercadopago.trial_days') : 0];
            $active = $this->scope->query($plan->billingVersions())->where('is_active', true)->first();
            $generation = $this->scope->query($plan->billingVersions())->max('id');
            if ($active && collect($terms)->every(fn ($value, $key) => (string) $active->$key === (string) $value)) {
                return BillingOperation::where('billing_plan_version_id', $active->id)->where('kind', 'create_plan')->firstOrFail();
            }
            $key = hash('sha256', json_encode([$this->scope->attributes(), $terms, $generation]));
            $id = (string) Str::uuid();

            return BillingOperation::firstOrCreate(['idempotency_key' => $key], $this->scope->attributes() + [
                'id' => $id, 'kind' => 'create_plan', 'request_data' => $terms + ['reason' => Str::limit($plan->name, 150, '').' [ACERCA '.$id.']'],
            ]);
        });
        if (! $this->claim($operation)) {
            return $operation->refresh();
        }
        try {
            $terms = $operation->request_data;
            $remote = $this->gateway->createPlan(['reason' => $terms['reason'], 'back_url' => $this->backUrl(),
                'auto_recurring' => $this->recurrence($terms)], $operation->idempotency_key);

            return $this->completePlan($operation, $remote);
        } catch (Throwable $error) {
            $this->uncertain($operation, $error);
        }
    }

    public function startCheckoutForCharge(Charge $charge, ?string $returnUrl = null, ?array $payer = null): BillingOperation
    {
        $this->scope->checkout();
        $this->scope->checkoutOrganization($charge->organization_id);
        $returnUrl = $this->checkoutReturnUrl($returnUrl);

        return $this->transaction->run($charge->organization_id, function (Organization $organization) use ($charge, $returnUrl, $payer) {
            // Recheck after the organization row is locked so a concurrent block cannot
            // race a new checkout operation into existence.
            $this->scope->checkoutOrganization($organization->id);
            $charge = Charge::whereKey($charge->id)->lockForUpdate()->with('payments')->firstOrFail();
            app(ClientCheckoutEligibility::class)->ensureTrialHasEnded($charge);
            if ($charge->organization_id !== $organization->id) {
                throw new BillingFailure('checkout_charge_organization_mismatch');
            }
            if ($charge->status === 'cancelled') {
                throw new BillingFailure('checkout_charge_cancelled');
            }
            $balance = $charge->balanceCents();
            if ($balance <= 0) {
                throw new BillingFailure('checkout_charge_paid');
            }

            $active = $this->scope->query($charge->billingOperations())
                ->where('kind', BillingOperation::KIND_CREATE_CHECKOUT)
                ->whereIn('status', BillingOperation::ACTIVE_CHECKOUT_STATUSES)
                ->oldest()
                ->first();
            if ($active) {
                $this->assertCheckoutSnapshot($active, $charge, $organization, $balance);

                return $active;
            }

            $completed = $this->scope->query($charge->billingOperations())
                ->where('kind', BillingOperation::KIND_CREATE_CHECKOUT)
                ->where('status', 'completed')
                ->get()
                ->sortByDesc(fn (BillingOperation $operation) => (int) ($operation->request_data['checkout_attempt'] ?? 1))
                ->first();
            if ($completed) {
                $this->assertHistoricalCheckoutSnapshot($completed, $charge, $organization);

                return $completed;
            }

            return $this->newCheckoutOperation($charge, $organization, $balance, 1, returnUrl: $returnUrl, payer: $payer);
        });
    }

    public function createCheckoutForCharge(Charge $charge, ?string $returnUrl = null, ?User $payer = null): array
    {
        app(ClientCheckoutEligibility::class)->ensureTrialHasEnded($charge);
        $this->scope->checkout();
        $this->scope->checkoutOrganization($charge->organization_id);
        $returnUrl = $this->checkoutReturnUrl($returnUrl);
        $payer ??= auth()->user();
        if (! $payer instanceof User) {
            throw new BillingFailure('checkout_payer_required');
        }
        $payerSnapshot = $this->checkoutPayer($payer);
        $this->scope->verifyAccount($this->gateway);
        $operation = $this->startCheckoutForCharge($charge, $returnUrl, $payerSnapshot);

        if ($operation->status === 'completed') {
            $this->checkoutResult($operation);
            try {
                $remote = $this->gateway->getCheckoutOrder((string) $operation->provider_resource_id);
                if ($this->completedCheckoutIsReusable($operation, $remote, $charge->fresh()->balanceCents())) {
                    return $this->checkoutResult($operation);
                }
            } catch (ProviderHttpFailure $error) {
                if ($error->httpStatus !== 404) {
                    throw $error;
                }
            }
            $operation = $this->renewCheckoutForCharge($charge, $operation, $returnUrl, $payerSnapshot);
        }
        if ($operation->status === 'uncertain') {
            throw new BillingFailure('checkout_creation_uncertain');
        }
        if (! $this->claim($operation)) {
            $operation->refresh();

            return $operation->status === 'completed'
                ? $this->checkoutResult($operation)
                : throw new BillingFailure($operation->status === 'uncertain' ? 'checkout_creation_uncertain' : 'checkout_creation_in_progress');
        }

        try {
            $snapshot = $operation->request_data;
            $remote = $this->gateway->createCheckoutOrder([
                'external_reference' => $snapshot['external_reference'],
                'amount_cents' => $snapshot['amount_cents'],
                'currency' => $snapshot['currency'],
                'concept' => $snapshot['concept'],
                'return_url' => $snapshot['return_url'] ?? $returnUrl,
                'payer_email' => $snapshot['payer_email'] ?? null,
            ], $operation->idempotency_key);

            return $this->completeCheckout($operation, $remote);
        } catch (Throwable $error) {
            $this->uncertain($operation, $error);
        }
    }

    private function renewCheckoutForCharge(Charge $charge, BillingOperation $previous, string $returnUrl, array $payer): BillingOperation
    {
        return $this->transaction->run($charge->organization_id, function (Organization $organization) use ($charge, $previous, $returnUrl, $payer) {
            // Recheck after locking the organization because it may have been blocked
            // while the historical provider Order was being inspected.
            $this->scope->checkoutOrganization($organization->id);
            $charge = Charge::whereKey($charge->id)->lockForUpdate()->with('payments')->firstOrFail();
            app(ClientCheckoutEligibility::class)->ensureTrialHasEnded($charge);
            if ($charge->organization_id !== $organization->id) {
                throw new BillingFailure('checkout_charge_organization_mismatch');
            }
            if ($charge->status === 'cancelled') {
                throw new BillingFailure('checkout_charge_cancelled');
            }
            $balance = $charge->balanceCents();
            if ($balance <= 0) {
                throw new BillingFailure('checkout_charge_paid');
            }

            $active = $this->scope->query($charge->billingOperations())
                ->where('kind', BillingOperation::KIND_CREATE_CHECKOUT)
                ->whereIn('status', BillingOperation::ACTIVE_CHECKOUT_STATUSES)
                ->oldest()
                ->first();
            if ($active) {
                $this->assertCheckoutSnapshot($active, $charge, $organization, $balance);

                return $active;
            }

            $previous = BillingOperation::whereKey($previous->id)->lockForUpdate()->firstOrFail();
            $this->scope->assertModel($previous);
            if ($previous->charge_id !== $charge->id || $previous->kind !== BillingOperation::KIND_CREATE_CHECKOUT || $previous->status !== 'completed') {
                throw new BillingFailure('checkout_operation_conflict');
            }
            $this->assertHistoricalCheckoutSnapshot($previous, $charge, $organization);

            return $this->newCheckoutOperation(
                $charge,
                $organization,
                $balance,
                (int) ($previous->request_data['checkout_attempt'] ?? 1) + 1,
                $previous->id,
                $returnUrl,
                $payer,
            );
        });
    }

    private function completedCheckoutIsReusable(BillingOperation $operation, array $remote, int $currentBalance): bool
    {
        $snapshot = $operation->request_data;
        $amount = $remote['amount'] ?? null;
        $this->assertCheckoutLiveMode($remote);
        if (($remote['id'] ?? null) !== $operation->provider_resource_id
            || ($remote['external_reference'] ?? null) !== ($snapshot['external_reference'] ?? null)
            || ! is_scalar($amount) || ! preg_match('/\A\d{1,10}(\.\d{1,2})?\z/', (string) $amount)
            || Money::cents((string) $amount) !== (int) ($snapshot['amount_cents'] ?? 0)
            || ($remote['currency'] ?? null) !== ($snapshot['currency'] ?? null)
            || (isset($remote['provider_account_id']) && (string) $remote['provider_account_id'] !== (string) config('mercadopago.account_id'))) {
            throw new BillingFailure('checkout_correlation_mismatch');
        }

        $status = $remote['status'] ?? null;
        if ($status === 'created' && (int) ($snapshot['balance_snapshot_cents'] ?? 0) === $currentBalance) {
            return true;
        }
        if ($status === 'created') {
            return false;
        }
        if (in_array($status, ['expired', 'canceled', 'cancelled', 'failed'], true)) {
            return false;
        }

        throw new BillingFailure('checkout_remote_status_not_reusable');
    }

    private function assertCheckoutSnapshot(BillingOperation $operation, Charge $charge, Organization $organization, int $balance): void
    {
        $snapshot = $operation->request_data;
        if ((int) ($snapshot['charge_id'] ?? 0) !== $charge->id
            || (int) ($snapshot['organization_id'] ?? 0) !== $organization->id
            || (int) ($snapshot['amount_cents'] ?? 0) !== $balance
            || (int) ($snapshot['balance_snapshot_cents'] ?? 0) !== $balance
            || ($snapshot['currency'] ?? null) !== $charge->currency
            || ($snapshot['concept'] ?? null) !== $charge->concept
            || ($snapshot['external_reference'] ?? null) !== $operation->id) {
            throw new BillingFailure('checkout_operation_conflict');
        }
    }

    private function assertHistoricalCheckoutSnapshot(BillingOperation $operation, Charge $charge, Organization $organization): void
    {
        $snapshot = $operation->request_data;
        if ((int) ($snapshot['charge_id'] ?? 0) !== $charge->id
            || (int) ($snapshot['organization_id'] ?? 0) !== $organization->id
            || (int) ($snapshot['amount_cents'] ?? 0) <= 0
            || (int) ($snapshot['amount_cents'] ?? 0) !== (int) ($snapshot['balance_snapshot_cents'] ?? 0)
            || ($snapshot['currency'] ?? null) !== $charge->currency
            || ($snapshot['concept'] ?? null) !== $charge->concept
            || ($snapshot['external_reference'] ?? null) !== $operation->id) {
            throw new BillingFailure('checkout_operation_conflict');
        }
    }

    private function newCheckoutOperation(
        Charge $charge,
        Organization $organization,
        int $balance,
        int $attempt,
        ?string $previous = null,
        ?string $returnUrl = null,
        ?array $payer = null,
    ): BillingOperation {
        $id = (string) Str::uuid();
        $snapshot = [
            'charge_id' => $charge->id,
            'organization_id' => $organization->id,
            'amount_cents' => $balance,
            'currency' => $charge->currency,
            'concept' => $charge->concept,
            'balance_snapshot_cents' => $balance,
            'external_reference' => $id,
            'checkout_attempt' => $attempt,
            'return_url' => $this->checkoutReturnUrl($returnUrl),
        ];
        if ($payer !== null) {
            $snapshot += $payer;
        }
        if ($previous !== null) {
            $snapshot['previous_checkout_operation_id'] = $previous;
        }

        return BillingOperation::create($this->scope->attributes() + [
            'id' => $id,
            'organization_id' => $organization->id,
            'charge_id' => $charge->id,
            'kind' => BillingOperation::KIND_CREATE_CHECKOUT,
            'status' => 'pending',
            'idempotency_key' => hash('sha256', 'create_checkout:'.$id),
            'request_data' => $snapshot,
        ]);
    }

    private function checkoutPayer(User $payer): array
    {
        $environment = config('mercadopago.environment');
        if ($environment === 'sandbox') {
            $configured = config('mercadopago.sandbox_payer_email');
            $email = is_string($configured) ? trim($configured) : '';
            if (filter_var($email, FILTER_VALIDATE_EMAIL) === false || mb_strlen($email) > 254
                || ! str_ends_with(strtolower($email), '@testuser.com')) {
                throw new BillingFailure('sandbox_payer_email_invalid');
            }
        } else {
            $email = trim((string) $payer->email);
            if (filter_var($email, FILTER_VALIDATE_EMAIL) === false || mb_strlen($email) > 254) {
                throw new BillingFailure('checkout_payer_email_invalid');
            }
            if ($environment === 'production' && str_ends_with(strtolower($email), '@testuser.com')) {
                throw new BillingFailure('production_payer_required');
            }
        }
        if ($payer->created_at === null) {
            throw new BillingFailure('checkout_payer_registration_date_missing');
        }

        return [
            'payer_email' => $email,
            'payer_registration_date' => $payer->created_at->clone()->utc()->format('Y-m-d\TH:i:s.v\Z'),
        ];
    }

    private function completeCheckout(BillingOperation $operation, array $remote): array
    {
        $snapshot = $operation->request_data;
        $amount = $remote['amount'] ?? null;
        $checkoutUrl = $remote['checkout_url'] ?? null;
        $this->assertCheckoutLiveMode($remote);
        if (! is_scalar($remote['id'] ?? null) || (string) $remote['id'] === ''
            || ! is_string($checkoutUrl) || filter_var($checkoutUrl, FILTER_VALIDATE_URL) === false
            || parse_url($checkoutUrl, PHP_URL_SCHEME) !== 'https' || parse_url($checkoutUrl, PHP_URL_USER) !== null
            || parse_url($checkoutUrl, PHP_URL_PASS) !== null
            || ($remote['external_reference'] ?? null) !== $snapshot['external_reference']
            || ! is_scalar($amount) || ! preg_match('/\A\d{1,10}(\.\d{1,2})?\z/', (string) $amount)
            || Money::cents((string) $amount) !== (int) $snapshot['amount_cents']
            || ($remote['currency'] ?? null) !== $snapshot['currency']
            || ($remote['status'] ?? null) !== 'created'
            || (isset($remote['provider_account_id']) && (string) $remote['provider_account_id'] !== (string) config('mercadopago.account_id'))) {
            throw new BillingFailure('checkout_correlation_mismatch');
        }

        $providerResult = [
            'id' => (string) $remote['id'],
            'status' => (string) $remote['status'],
            'status_detail' => is_scalar($remote['status_detail'] ?? null) ? (string) $remote['status_detail'] : null,
            'checkout_url' => $checkoutUrl,
            'external_reference' => (string) $remote['external_reference'],
            'amount' => (string) $amount,
            'currency' => (string) $remote['currency'],
        ];

        $operation = DB::transaction(function () use ($operation, $snapshot, $providerResult) {
            $locked = BillingOperation::whereKey($operation->id)->lockForUpdate()->firstOrFail();
            if ($locked->status === 'completed') {
                return $locked;
            }
            if ($locked->status !== 'processing') {
                throw new BillingFailure('checkout_operation_state_mismatch');
            }
            $snapshot['provider_result'] = $providerResult;
            $locked->update([
                'provider_resource_id' => $providerResult['id'],
                'request_data' => $snapshot,
                'status' => 'completed',
                'completed_at' => now(),
                'last_error' => null,
                'next_attempt_at' => null,
            ]);

            return $locked;
        });

        return $this->checkoutResult($operation);
    }

    private function assertCheckoutLiveMode(array $remote): void
    {
        try {
            $this->scope->assertLiveMode($remote);
        } catch (BillingFailure) {
            throw new BillingFailure('checkout_correlation_mismatch');
        }
    }

    private function checkoutResult(BillingOperation $operation): array
    {
        $provider = $operation->request_data['provider_result'] ?? null;
        if (! is_array($provider) || ! is_string($provider['checkout_url'] ?? null)
            || ! is_string($operation->provider_resource_id) || $operation->provider_resource_id === ''
            || ($provider['id'] ?? null) !== $operation->provider_resource_id) {
            throw new BillingFailure('checkout_result_invalid');
        }

        return [
            'operation' => $operation,
            'provider_order_id' => $operation->provider_resource_id,
            'checkout_url' => $provider['checkout_url'],
            'provider_status' => $provider['status'] ?? null,
        ];
    }

    private function completePlan(BillingOperation $operation, array $remote): BillingOperation
    {
        $terms = $operation->request_data;
        $this->scope->account($remote);
        $this->validateTerms($remote, $terms);
        if (($remote['reason'] ?? null) !== $terms['reason'] || empty($remote['id'])) {
            throw new BillingFailure('plan_correlation_mismatch');
        }

        return DB::transaction(function () use ($operation, $remote, $terms) {
            $plan = Plan::whereKey($terms['plan_id'])->lockForUpdate()->firstOrFail();
            $operation->refresh();
            if ($operation->status === 'completed') {
                return $operation;
            }
            $versions = $this->scope->query(BillingPlanVersion::where('plan_id', $terms['plan_id']));
            $number = (int) (clone $versions)->max('version') + 1;
            $active = $plan->is_active && $plan->price === $terms['amount'] && $plan->currency === $terms['currency'] && $plan->billing_interval === $terms['billing_interval'];
            if ($active) {
                $versions->update(['is_active' => false]);
            }
            $version = BillingPlanVersion::create($this->scope->attributes() + collect($terms)->only(['plan_id', 'amount', 'currency', 'billing_interval', 'trial_days'])->all() + [
                'provider_plan_id' => (string) $remote['id'], 'version' => $number, 'is_active' => $active,
            ]);
            $operation->update(['billing_plan_version_id' => $version->id, 'provider_resource_id' => (string) $remote['id'],
                'status' => 'completed', 'completed_at' => now(), 'last_error' => null, 'next_attempt_at' => null]);

            return $operation;
        });
    }

    private function ensureNoTrialConversion(Organization $organization): void
    {
        \App\Services\PermanentDemo::assertBillable($organization->id);
        if ($organization->subscriptions()->where('is_current', true)
            ->where(fn ($q) => $q->where('is_free_trial', true)
                ->orWhere(fn ($next) => $next->whereNotNull('trial_subscription_id')->whereNull('paid_through')))->exists()) {
            throw new BillingFailure('trial_requires_individual_checkout');
        }
    }

    public function start(Organization $organization, BillingPlanVersion $version, string $payerEmail, #[\SensitiveParameter] string $cardToken, string $key): BillingOperation
    {
        app(\App\Services\SitePolicy::class)->assertPaymentMutationAllowed();
        $this->ensureNoTrialConversion($organization);
        $this->backUrl();
        $this->scope->organization($organization->id);
        $this->scope->assertModel($version);
        $this->scope->verifyAccount($this->gateway);
        $operation = $this->transaction->run($organization->id, function () use ($organization, $version, $key) {
            $this->ensureNoTrialConversion($organization);
            $existing = BillingOperation::where('idempotency_key', $key)->first();
            if ($existing) {
                $this->scope->assertModel($existing);
                if ($existing->organization_id !== $organization->id || $existing->billing_plan_version_id !== $version->id || $existing->kind !== 'create_subscription') {
                    throw new BillingFailure('operation_correlation_mismatch');
                }

                return $existing;
            }
            $version->refresh();
            if (! $version->is_active) {
                throw new BillingFailure('plan_version_inactive');
            }
            $current = $organization->currentSubscription()->first();
            // V1 starts new test contracts; it never replaces a paid/current automatic contract.
            if ($current && (($current->billing_mode === 'automatic' && ! $current->cancel_at_period_end) || $current->paid_through?->isFuture()
                || $current->ends_at?->isFuture() || $current->renews_at?->isFuture())) {
                throw new BillingFailure('existing_contract_requires_next_cycle');
            }
            if ($this->scope->query(BillingOperation::where('organization_id', $organization->id))->where('kind', 'create_subscription')->where('status', '!=', 'failed')->whereNull('subscription_id')->exists()) {
                throw new BillingFailure('subscription_operation_already_exists');
            }

            return BillingOperation::create($this->scope->attributes() + ['id' => (string) Str::uuid(), 'organization_id' => $organization->id,
                'billing_plan_version_id' => $version->id, 'kind' => 'create_subscription', 'idempotency_key' => $key,
                'request_data' => ['previous_subscription_id' => $current?->id,
                    'commercial_snapshot' => app(CommercialTerms::class)->freeze($version->plan)],
            ]);
        });
        if (! $this->claim($operation)) {
            return $operation->refresh();
        }
        try {
            $payload = ['preapproval_plan_id' => $version->provider_plan_id,
                'reason' => 'ACERCA '.$version->plan->name, 'external_reference' => $operation->id,
                'payer_email' => $payerEmail, 'card_token_id' => $cardToken, 'status' => 'authorized', 'back_url' => $this->backUrl()];
            $this->preapprovalDiagnostic->inspectAndGuard($organization, $operation, $payload);
            $remote = $this->gateway->createSubscription($payload, $operation->idempotency_key);

            return $this->completeSubscription($operation, $remote);
        } catch (Throwable $error) {
            $this->uncertain($operation, $error);
        }
    }

    private function completeSubscription(BillingOperation $operation, array $remote): BillingOperation
    {
        $this->validateSubscription($remote, $operation);
        // Authorization is NOT proof of payment. Keep the commercial contract untouched.
        $operation->update(['provider_resource_id' => (string) $remote['id'], 'status' => 'completed',
            'completed_at' => now(), 'last_error' => null, 'next_attempt_at' => null]);

        return $operation;
    }

    public function recover(BillingOperation $operation, string $resourceId): BillingOperation
    {
        $this->scope->assertModel($operation);
        $this->scope->verifyAccount($this->gateway);
        if ($operation->organization_id) {
            $this->scope->organization($operation->organization_id);
        }

        return match ($operation->kind) {
            'create_plan' => $this->completePlan($operation, $this->gateway->getPlan($resourceId)),
            'create_subscription' => $this->completeSubscription($operation, $this->gateway->getSubscription($resourceId)),
            default => throw new BillingFailure('operation_not_recoverable'),
        };
    }

    public function cancel(Subscription $subscription): BillingOperation
    {
        app(\App\Services\SitePolicy::class)->assertPaymentMutationAllowed();
        $this->scope->assertModel($subscription);
        $this->scope->organization($subscription->organization_id);
        $this->scope->verifyAccount($this->gateway);
        $operation = $this->transaction->run($subscription->organization_id, function () use ($subscription) {
            $subscription->refresh();
            $subscription->update(['cancel_requested_at' => $subscription->cancel_requested_at ?? now()]);

            return BillingOperation::firstOrCreate(['idempotency_key' => hash('sha256', 'cancel:'.$subscription->id)], $this->scope->attributes() + [
                'id' => (string) Str::uuid(), 'organization_id' => $subscription->organization_id, 'subscription_id' => $subscription->id,
                'kind' => 'cancel_subscription', 'request_data' => [], 'provider_resource_id' => $subscription->provider_subscription_id,
            ]);
        });
        if (in_array($operation->status, ['uncertain', 'failed'], true) || ($operation->status === 'processing' && $operation->updated_at->lt(now()->subMinutes(2)))) {
            try {
                $remote = $this->gateway->getSubscription($subscription->provider_subscription_id);
                $this->scope->account($remote);
                if ((string) ($remote['id'] ?? '') !== $subscription->provider_subscription_id) {
                    throw new BillingFailure('subscription_correlation_mismatch');
                }
                if (in_array($remote['status'] ?? '', ['cancelled', 'canceled'], true)) {
                    return $this->completeCancellation($subscription, $operation, $remote);
                }
                // A repeated cancellation PUT is safe; creation POSTs never use this path.
                BillingOperation::whereKey($operation->id)->where('status', $operation->status)->update(['status' => 'pending']);
            } catch (Throwable $error) {
                $this->uncertain($operation, $error);
            }
        }
        if (! $this->claim($operation)) {
            return $operation->refresh();
        }
        try {
            // Stop remote future collections now; local access lasts through paid_through.
            $remote = $this->gateway->updateSubscription($subscription->provider_subscription_id, ['status' => 'cancelled'], $operation->idempotency_key);

            return $this->completeCancellation($subscription, $operation, $remote);
        } catch (Throwable $error) {
            $this->uncertain($operation, $error);
        }
    }

    private function completeCancellation(Subscription $subscription, BillingOperation $operation, array $remote): BillingOperation
    {
        $this->scope->account($remote);
        if ((string) ($remote['id'] ?? '') !== $subscription->provider_subscription_id || ! in_array($remote['status'] ?? '', ['cancelled', 'canceled'], true)) {
            throw new BillingFailure('cancellation_not_confirmed');
        }
        $this->transaction->run($subscription->organization_id, function () use ($subscription, $operation, $remote) {
            $subscription->refresh()->update(['cancel_at_period_end' => true, 'cancelled_at' => now(), 'provider_status' => $remote['status'],
                'provider_updated_at' => $remote['last_modified'] ?? now(), 'last_synced_at' => now(), 'ends_at' => $subscription->paid_through ?? $subscription->trial_ends_at ?? now()]);
            $operation->update(['status' => 'completed', 'completed_at' => now(), 'last_error' => null]);
        });

        return $operation;
    }

    public function validateSubscription(array $remote, BillingOperation $operation): void
    {
        $this->scope->assertModel($operation);
        $version = $operation->planVersion;
        $this->scope->assertModel($version);
        $this->scope->account($remote);
        if (empty($remote['id']) || ($remote['external_reference'] ?? '') !== $operation->id
            || ($remote['preapproval_plan_id'] ?? '') !== $version->provider_plan_id
            || ($operation->provider_resource_id && $operation->provider_resource_id !== (string) $remote['id'])) {
            throw new BillingFailure('subscription_correlation_mismatch');
        }
        $this->validateTerms($remote, $version->toArray(), false);
    }

    public function validateTerms(array $remote, array $terms, bool $checkTrial = true): void
    {
        $recurrence = $remote['auto_recurring'] ?? [];
        if (! isset($recurrence['transaction_amount']) || ! is_scalar($recurrence['transaction_amount'])
            || ! preg_match('/\A\d{1,10}(\.\d{1,2})?\z/', (string) $recurrence['transaction_amount'])
            || Money::cents((string) $recurrence['transaction_amount']) !== Money::cents((string) $terms['amount'])
            || ($recurrence['currency_id'] ?? '') !== $terms['currency'] || ($recurrence['frequency_type'] ?? '') !== 'months'
            || (int) ($recurrence['frequency'] ?? 0) !== ($terms['billing_interval'] === 'yearly' ? 12 : 1)) {
            throw new BillingFailure('commercial_terms_mismatch');
        }
        if ($checkTrial && ((int) data_get($recurrence, 'free_trial.frequency', 0) !== (int) $terms['trial_days']
            || ($terms['trial_days'] > 0 && data_get($recurrence, 'free_trial.frequency_type') !== 'days'))) {
            throw new BillingFailure('trial_terms_mismatch');
        }
    }

    private function recurrence(array $terms): array
    {
        $data = ['frequency' => $terms['billing_interval'] === 'yearly' ? 12 : 1, 'frequency_type' => 'months',
            'transaction_amount' => (float) $terms['amount'], 'currency_id' => $terms['currency']];
        if ($terms['trial_days'] > 0) {
            $data['free_trial'] = ['frequency' => $terms['trial_days'], 'frequency_type' => 'days'];
        }

        return $data;
    }

    private function backUrl(): string
    {
        $url = config('mercadopago.back_url');
        if (! is_string($url) || ! filter_var($url, FILTER_VALIDATE_URL) || parse_url($url, PHP_URL_SCHEME) !== 'https' || parse_url($url, PHP_URL_USER)) {
            throw new BillingFailure('https_back_url_required');
        }

        return $url;
    }

    private function checkoutReturnUrl(?string $url): string
    {
        $url ??= $this->backUrl();
        if (! filter_var($url, FILTER_VALIDATE_URL) || parse_url($url, PHP_URL_SCHEME) !== 'https'
            || parse_url($url, PHP_URL_USER) !== null || parse_url($url, PHP_URL_PASS) !== null) {
            throw new BillingFailure('https_back_url_required');
        }

        return $url;
    }

    private function claim(BillingOperation $operation): bool
    {
        $retryable = $operation->kind === 'create_plan' ? ['pending', 'failed'] : ['pending'];

        return BillingOperation::whereKey($operation->id)->whereIn('status', $retryable)->update(['status' => 'processing', 'attempts' => DB::raw('attempts + 1')]) === 1;
    }

    private function uncertain(BillingOperation $operation, Throwable $error): never
    {
        $code = $error instanceof BillingFailure ? $error->getMessage() : 'local_completion_failed';
        $publicCode = $error instanceof ProviderHttpFailure ? $error->publicCode() : $code;
        $status = $error instanceof ProviderHttpFailure ? $error->httpStatus : null;
        $definitive = $status !== null
            ? in_array($status, [400, 401, 403, 404, 422], true)
            : in_array($code, ['provider_http_400', 'provider_http_401', 'provider_http_403', 'provider_http_404', 'provider_http_422'], true);
        $operation->update(['status' => $definitive ? 'failed' : 'uncertain', 'last_error' => $code]);
        Log::warning('billing.operation', ['operation_id' => $operation->id, 'organization_id' => $operation->organization_id,
            'result' => $publicCode] + ($error instanceof ProviderHttpFailure ? $error->logContext() : []));
        throw new BillingFailure($publicCode);
    }
}
