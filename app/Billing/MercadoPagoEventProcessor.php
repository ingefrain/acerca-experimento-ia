<?php

namespace App\Billing;

use App\Models\BillingEvent;
use App\Models\BillingOperation;
use App\Models\BillingPlanVersion;
use App\Models\Charge;
use App\Models\Organization;
use App\Models\Payment;
use App\Models\Subscription;
use App\Services\AgendaTransaction;
use App\Services\BillingLifecycleNotifications;
use App\Services\CommercialTerms;
use App\Services\ContractualCoverageResult;
use App\Services\ContractualCoverageService;
use App\Services\Money;
use App\Services\NotificationDispatcher;
use App\Tenancy\OrganizationContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class MercadoPagoEventProcessor
{
    public function __construct(private BillingGateway $gateway, private ProviderScope $scope,
        private BillingOperations $operations, private AgendaTransaction $transaction,
        private ContractualCoverageService $coverage, private NotificationDispatcher $notifications,
        private CheckoutOrderReconciliationService $checkoutReconciliation) {}

    public function process(int $eventId): void
    {
        // Workers/reconciliation must not inherit a browser's selected organization.
        $context = app(OrganizationContext::class);
        $previous = clone $context;
        $context->clear();
        $event = null;
        try {
            $claimed = BillingEvent::whereKey($eventId)->where('available_at', '<=', now())
                ->whereIn('status', ['received', 'failed', 'processing'])
                ->update(['status' => 'processing', 'attempts' => DB::raw('attempts + 1'), 'available_at' => now()->addMinutes(2)]);
            if (! $claimed) {
                return;
            }
            $event = BillingEvent::findOrFail($eventId);
            $this->scope->assertModel($event);
            if ($event->topic === 'order' && $this->ignoreUnrelatedCheckoutReference($event)) {
                return;
            }
            $this->scope->verifyAccount($this->gateway);
            // All HTTP finishes before the organization lock is acquired.
            if ($event->topic === 'order') {
                $this->order($event);

                return;
            }
            if ($event->topic === 'subscription_preapproval_plan') {
                $this->plan($event);

                return;
            }
            [$remote, $invoice, $payment] = $this->fetch($event);
            $operation = $this->resolve($remote);
            if ($event->organization_id !== null && $event->organization_id !== $operation->organization_id) {
                throw new BillingFailure('event_organization_mismatch');
            }
            $this->scope->organization($operation->organization_id);
            $this->operations->validateSubscription($remote, $operation);
            if ($invoice) {
                $this->validateInvoice($invoice, $payment, $remote, $operation->planVersion);
            }
            $this->transaction->run($operation->organization_id, function () use ($event, $operation, $remote, $invoice, $payment) {
                if (! $this->ownsLease($event)) {
                    return;
                }
                $operation->refresh();
                $this->operations->validateSubscription($remote, $operation);
                if (! $operation->provider_resource_id) {
                    $operation->update(['provider_resource_id' => (string) $remote['id'], 'status' => 'completed', 'completed_at' => now(), 'last_error' => null]);
                }
                $subscription = $operation->subscription;
                if ($subscription) {
                    $this->validateLocalSubscription($subscription, $operation);
                }
                if ($invoice && ($payment['status'] ?? '') === 'approved') {
                    $subscription ??= $this->activate($operation, $remote, $invoice);
                    $this->receiveMoney($subscription, $operation, $invoice, $payment);
                } elseif ($payment && in_array($payment['status'] ?? '', ['refunded', 'charged_back'], true)) {
                    throw new BillingFailure('financial_reversal_requires_review');
                }
                if ($subscription) {
                    $this->updateProviderState($subscription, $remote);
                }
                // Pending/rejected attempts remain in the inbox, never as received money.
                $event->update(['organization_id' => $operation->organization_id, 'payload' => $event->payload + [
                    'subscription_id' => (string) $remote['id'], 'invoice_id' => isset($invoice['id']) ? (string) $invoice['id'] : null,
                    'payment_id' => isset($payment['id']) ? (string) $payment['id'] : null,
                    'payment_status' => $payment['status'] ?? null, 'subscription_status' => $remote['status'] ?? null,
                ]]);
                $this->finish($event);
            });
        } catch (Throwable $error) {
            if ($event) {
                $code = $error instanceof BillingFailure ? $error->getMessage() : 'processing_failed';
                BillingEvent::whereKey($event->id)->where('attempts', $event->attempts)->where('status', 'processing')
                    ->update(['status' => 'failed', 'last_error' => $code, 'available_at' => now()->addSeconds(min(3600, 30 * (2 ** min($event->attempts, 6))))]);
                app(NotificationDispatcher::class)->afterCommit(fn () => app(NotificationDispatcher::class)->billingEvent($event->fresh()));
                Log::warning('billing.event', ['event_id' => $event->id, 'resource_id' => $event->resource_id, 'result' => $code]);
            }
        } finally {
            foreach (get_object_vars($previous) as $property => $value) {
                $context->$property = $value;
            }
        }
    }

    private function ignoreUnrelatedCheckoutReference(BillingEvent $event): bool
    {
        $reference = data_get($event->payload, 'data.external_reference');
        if (! is_string($reference) || $reference === '' || Str::isUuid($reference)) {
            return false;
        }

        $event->update(['payload' => $event->payload + ['result' => 'unrelated_checkout_reference']]);
        $this->finish($event, 'ignored');

        return true;
    }

    private function order(BillingEvent $event): void
    {
        try {
            $remote = $this->gateway->getCheckoutOrder($event->resource_id);
        } catch (ProviderHttpFailure $error) {
            $result = match (true) {
                $error->httpStatus === 404 => 'provider_order_not_found',
                $error->httpStatus === 400 && $this->invalidOrderPath($error) => 'provider_order_invalid_or_simulated',
                default => null,
            };
            if ($result === null) {
                throw $error;
            }
            $event->update(['payload' => $event->payload + ['result' => $result]]);
            $this->finish($event, 'ignored');

            return;
        }
        $this->sameId($remote, $event->resource_id);
        $result = $this->checkoutReconciliation->reconcileRemote($remote, expectedOrganizationId: $event->organization_id);
        $event->update(['organization_id' => $result->operation->organization_id, 'payload' => $event->payload + [
            'operation_id' => $result->operation->id,
            'charge_id' => $result->charge->id,
            'order_status' => $result->orderStatus,
            'payment_status' => $result->providerPaymentStatus,
            'provider_payment_id' => $result->providerPaymentId,
            'result' => $result->outcome,
        ]]);
        $this->finish($event);
    }

    private function invalidOrderPath(ProviderHttpFailure $error): bool
    {
        if (in_array('invalid_path_param', [
            $error->diagnostic['error'] ?? null,
            $error->diagnostic['code'] ?? null,
            $error->diagnostic['error_code'] ?? null,
        ], true)) {
            return true;
        }

        return collect($error->diagnostic['causes'] ?? [])
            ->contains(fn (array $cause) => ($cause['code'] ?? null) === 'invalid_path_param');
    }

    private function fetch(BillingEvent $event): array
    {
        $invoice = $payment = null;
        if ($event->topic === 'subscription_preapproval') {
            $remote = $this->gateway->getSubscription($event->resource_id);
            $this->sameId($remote, $event->resource_id);

            return [$remote, null, null];
        }
        if ($event->topic === 'payment') {
            $payment = $this->gateway->getPayment($event->resource_id);
            $this->sameId($payment, $event->resource_id);
            $this->scope->account($payment);
            $matches = collect($this->gateway->findInvoiceByPayment($event->resource_id)['results'] ?? [])
                ->filter(fn ($row) => (string) data_get($row, 'payment.id') === $event->resource_id)->values();
            if ($matches->count() !== 1) {
                throw new BillingFailure('invoice_not_uniquely_resolved');
            }
            $id = (string) $matches[0]['id'];
            $invoice = $this->gateway->getAuthorizedPayment($id);
            $this->sameId($invoice, $id);
            if ((string) data_get($invoice, 'payment.id') !== $event->resource_id) {
                throw new BillingFailure('invoice_payment_mismatch');
            }
        } elseif ($event->topic === 'subscription_authorized_payment') {
            $invoice = $this->gateway->getAuthorizedPayment($event->resource_id);
            $this->sameId($invoice, $event->resource_id);
            if ($id = data_get($invoice, 'payment.id')) {
                $payment = $this->gateway->getPayment((string) $id);
                $this->sameId($payment, (string) $id);
            }
        } else {
            throw new BillingFailure('unsupported_topic');
        }
        $remote = $this->gateway->getSubscription((string) ($invoice['preapproval_id'] ?? ''));
        $this->sameId($remote, (string) ($invoice['preapproval_id'] ?? ''));

        return [$remote, $invoice, $payment];
    }

    private function resolve(array $remote): BillingOperation
    {
        $reference = $remote['external_reference'] ?? '';
        if (! is_string($reference) || ! Str::isUuid($reference)) {
            throw new BillingFailure('unknown_subscription_reference');
        }
        $operation = $this->scope->query(BillingOperation::whereKey($reference))->where('kind', 'create_subscription')->first();
        if (! $operation || ! $operation->organization_id || ! $operation->billing_plan_version_id) {
            throw new BillingFailure('unknown_subscription_reference');
        }

        return $operation;
    }

    private function validateInvoice(array $invoice, ?array $payment, array $remote, BillingPlanVersion $version): void
    {
        if ((string) ($invoice['preapproval_id'] ?? '') !== (string) $remote['id']) {
            throw new BillingFailure('invoice_subscription_mismatch');
        }
        $this->validateAmount($invoice, $version);
        $this->date($invoice['debit_date'] ?? null);
        if ($payment) {
            $this->scope->account($payment);
            if (($payment['live_mode'] ?? null) !== false) {
                throw new BillingFailure('sandbox_payment_required');
            }
            $this->validateAmount($payment, $version);
            if ((string) ($payment['id'] ?? '') !== (string) data_get($invoice, 'payment.id')) {
                throw new BillingFailure('invoice_payment_mismatch');
            }
            // Not every provider payment returns this optional field; invoice+preapproval are authoritative.
            if (filled($payment['external_reference'] ?? null) && (string) $payment['external_reference'] !== (string) $remote['external_reference']) {
                throw new BillingFailure('payment_reference_mismatch');
            }
        }
    }

    private function validateAmount(array $resource, BillingPlanVersion $version): void
    {
        $value = $resource['transaction_amount'] ?? null;
        if (! is_scalar($value) || ! preg_match('/\A\d{1,10}(\.\d{1,2})?\z/', (string) $value)
            || Money::cents((string) $value) !== Money::cents($version->amount) || ($resource['currency_id'] ?? '') !== $version->currency) {
            throw new BillingFailure('amount_or_currency_mismatch');
        }
    }

    private function validateLocalSubscription(Subscription $subscription, BillingOperation $operation): void
    {
        $this->scope->assertModel($subscription);
        $version = $operation->planVersion;
        if ($subscription->organization_id !== $operation->organization_id || $subscription->external_reference !== $operation->id
            || $subscription->provider_plan_version_id !== $operation->billing_plan_version_id
            || $subscription->provider_subscription_id !== $operation->provider_resource_id
            || $subscription->plan_id !== $version->plan_id || Money::cents($subscription->amount) !== Money::cents($version->amount)
            || $subscription->currency !== $version->currency || $subscription->billing_interval !== $version->billing_interval) {
            throw new BillingFailure('local_tenant_correlation_mismatch');
        }
    }

    private function activate(BillingOperation $operation, array $remote, array $invoice): Subscription
    {
        $current = Subscription::where('organization_id', $operation->organization_id)->where('is_current', true)->first();
        if ($current?->id !== ($operation->request_data['previous_subscription_id'] ?? null)
            || ($current && ($current->paid_through?->isFuture() || $current->ends_at?->isFuture() || $current->renews_at?->isFuture()))) {
            throw new BillingFailure('commercial_contract_changed');
        }
        $version = $operation->planVersion;
        $current?->update(['is_current' => false]);
        $subscription = Subscription::create($this->scope->attributes() + [
            'organization_id' => $operation->organization_id, 'plan_id' => $version->plan_id, 'is_current' => true,
            'billing_mode' => 'automatic', 'status' => 'active', 'starts_at' => $this->periodStart($invoice),
            'amount' => $version->amount, 'currency' => $version->currency, 'billing_interval' => $version->billing_interval,
            'provider_plan_version_id' => $version->id, 'provider_subscription_id' => (string) $remote['id'], 'external_reference' => $operation->id,
        ]);
        if ($snapshot = $operation->request_data['commercial_snapshot'] ?? null) {
            app(CommercialTerms::class)->apply($subscription, $snapshot, null);
        }
        $operation->update(['subscription_id' => $subscription->id, 'provider_resource_id' => (string) $remote['id'], 'status' => 'completed', 'completed_at' => $operation->completed_at ?? now()]);

        return $subscription;
    }

    private function receiveMoney(Subscription $subscription, BillingOperation $operation, array $invoice, array $payment): void
    {
        $start = $this->periodStart($invoice);
        $end = $this->coverage->periodEnd($subscription, $start);
        if ($subscription->cancel_at_period_end && $subscription->paid_through && $start->gte($subscription->paid_through)) {
            throw new BillingFailure('payment_after_cancellation_requires_review');
        }
        $existingPayment = $this->scope->query(Payment::where('provider_payment_id', (string) $payment['id']))->first();
        if ($existingPayment) {
            $charge = $existingPayment->charge;
            if ($existingPayment->organization_id !== $operation->organization_id || $existingPayment->subscription_id !== $subscription->id
                || $charge->provider_invoice_id !== (string) $invoice['id'] || ! $charge->period_start?->eq($start)) {
                throw new BillingFailure('payment_already_bound_elsewhere');
            }

            $this->applyCoverage($subscription, $charge, $existingPayment->paid_at, $start, $end);

            return;
        }
        $charge = $this->scope->query(Charge::where('provider_invoice_id', (string) $invoice['id']))->first();
        if ($charge && ($charge->organization_id !== $operation->organization_id || $charge->subscription_id !== $subscription->id || ! $charge->period_start?->eq($start))) {
            throw new BillingFailure('invoice_already_bound_elsewhere');
        }
        if (Charge::where('subscription_id', $subscription->id)->where('kind', 'subscription')
            ->where('provider_invoice_id', '!=', (string) $invoice['id'])->where('period_start', '<', $end)->where('period_end', '>', $start)->exists()) {
            throw new BillingFailure('overlapping_cycle_requires_review');
        }
        $cycle = Charge::where('subscription_id', $subscription->id)->where('kind', 'subscription')->where('period_start', $start)->first();
        if (($cycle && $cycle->provider_invoice_id !== (string) $invoice['id']) || ($charge && $charge->payments()->exists())) {
            throw new BillingFailure('cycle_already_paid_requires_review');
        }
        $charge ??= Charge::create($this->scope->attributes() + [
            'organization_id' => $operation->organization_id, 'subscription_id' => $subscription->id, 'kind' => 'subscription',
            'period_start' => $start, 'period_end' => $end, 'amount' => $subscription->amount, 'currency' => $subscription->currency,
            'due_date' => $start->toDateString(), 'status' => 'pending', 'concept' => 'Suscripción ACERCA · '.$start->format('Y-m-d'),
            'provider_invoice_id' => (string) $invoice['id'], 'provider_invoice_status' => $invoice['status'] ?? null,
            'provider_updated_at' => $this->date($invoice['last_modified'] ?? $invoice['debit_date']),
        ]);
        if ($charge->status === 'cancelled' || Money::cents($charge->amount) !== Money::cents($subscription->amount) || $charge->currency !== $subscription->currency) {
            throw new BillingFailure('local_charge_mismatch');
        }
        $localPayment = Payment::create($this->scope->attributes() + [
            'organization_id' => $operation->organization_id, 'subscription_id' => $subscription->id, 'charge_id' => $charge->id,
            'origin' => 'provider', 'amount' => $subscription->amount, 'currency' => $subscription->currency,
            'paid_at' => $this->date($payment['date_approved'] ?? null), 'payment_method' => 'card', 'concept' => $charge->concept,
            'idempotency_key' => (string) Str::uuid(), 'provider_payment_id' => (string) $payment['id'], 'provider_status' => 'approved',
            'provider_updated_at' => $this->date($payment['date_last_updated'] ?? $payment['date_approved']),
        ]);
        $charge->update(['status' => 'paid']);
        $this->applyCoverage($subscription, $charge, $localPayment->paid_at, $start, $end);
    }

    private function applyCoverage(Subscription $subscription, Charge $charge, CarbonImmutable $effectiveAt,
        CarbonImmutable $start, CarbonImmutable $end): ContractualCoverageResult
    {
        // The validated provider invoice remains the economic cycle; webhook arrival never shifts coverage.
        $result = $this->coverage->apply($subscription, $charge, $effectiveAt, $start, $end);
        if ($result->reactivated) {
            $subscriptionId = $subscription->id;
            $chargeId = $charge->id;
            $this->notifications->afterCommit(function () use ($subscriptionId, $chargeId) {
                app(BillingLifecycleNotifications::class)->reactivated(
                    Subscription::withoutGlobalScope('tenant')->findOrFail($subscriptionId),
                    Charge::withoutGlobalScope('tenant')->findOrFail($chargeId),
                );
            });
        }

        return $result;
    }

    private function updateProviderState(Subscription $subscription, array $remote): void
    {
        $modified = $this->date($remote['last_modified'] ?? null);
        if ($subscription->provider_updated_at && $modified->lt($subscription->provider_updated_at)) {
            return;
        }
        $state = $remote['status'] ?? '';
        if (! in_array($state, ['pending', 'authorized', 'paused', 'cancelled', 'canceled'], true)) {
            throw new BillingFailure('unknown_subscription_status');
        }
        $data = ['provider_status' => $state, 'provider_updated_at' => $modified, 'last_synced_at' => now(),
            'provider_next_payment_at' => empty($remote['next_payment_date']) ? null : $this->date($remote['next_payment_date'])];
        if (in_array($state, ['cancelled', 'canceled'], true)) {
            $data += ['cancel_at_period_end' => true, 'cancelled_at' => $subscription->cancelled_at ?? $modified,
                'ends_at' => $subscription->paid_through ?? $subscription->trial_ends_at ?? now()];
        }
        $subscription->update($data);
    }

    private function plan(BillingEvent $event): void
    {
        $remote = $this->gateway->getPlan($event->resource_id);
        $this->sameId($remote, $event->resource_id);
        $this->scope->account($remote);
        $version = $this->scope->query(BillingPlanVersion::where('provider_plan_id', $event->resource_id))->first();
        $mismatch = null;
        if ($version) {
            try {
                $this->operations->validateTerms($remote, $version->toArray());
                if (isset($remote['status']) && $remote['status'] !== 'active') {
                    throw new BillingFailure('remote_plan_inactive');
                }
            } catch (BillingFailure $error) {
                $mismatch = $error->getMessage();
            }
        }
        DB::transaction(function () use ($event, $version, $mismatch) {
            if (! $this->ownsLease($event)) {
                return;
            }
            if (! $version) {
                $this->finish($event, 'ignored');

                return;
            }
            if ($mismatch) {
                // Freeze new signups; historical contracts retain their snapshot.
                $version->update(['is_active' => false]);
                $event->update(['status' => 'failed', 'last_error' => $mismatch, 'available_at' => now()->addHour()]);
                app(NotificationDispatcher::class)->afterCommit(fn () => app(NotificationDispatcher::class)->billingEvent($event->fresh()));
                Log::warning('billing.event', ['event_id' => $event->id, 'resource_id' => $event->resource_id, 'result' => $mismatch]);

                return;
            }
            $this->finish($event);
        });
    }

    private function ownsLease(BillingEvent $event): bool
    {
        return BillingEvent::whereKey($event->id)->where('status', 'processing')->where('attempts', $event->attempts)->lockForUpdate()->exists();
    }

    private function finish(BillingEvent $event, string $status = 'processed'): void
    {
        $event->update(['status' => $status, 'processed_at' => now(), 'last_error' => null]);
        if ($operationId = $event->payload['operation_id'] ?? null) {
            $this->scope->query(BillingOperation::whereKey($operationId))->where('kind', 'sync_subscription')
                ->where('organization_id', $event->organization_id)->where('provider_resource_id', $event->resource_id)
                ->update(['status' => 'completed', 'completed_at' => now()]);
        }
        app(NotificationDispatcher::class)->billingEvent($event);
        Log::info('billing.event', ['event_id' => $event->id, 'organization_id' => $event->organization_id, 'resource_id' => $event->resource_id, 'result' => $status]);
    }

    private function sameId(array $resource, string $id): void
    {
        if ((string) ($resource['id'] ?? '') !== $id) {
            throw new BillingFailure('remote_resource_mismatch');
        }
    }

    private function date(mixed $value): CarbonImmutable
    {
        if (! is_string($value) || ! preg_match('/\A\d{4}-\d{2}-\d{2}T.+(?:Z|[+-]\d{2}:\d{2})\z/', $value)) {
            throw new BillingFailure('provider_date_missing');
        }

        return CarbonImmutable::parse($value)->utc();
    }

    private function periodStart(array $invoice): CarbonImmutable
    {
        return $this->date($invoice['debit_date'])->startOfDay();
    }
}
