<?php

namespace App\Billing;

use App\Models\BillingOperation;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Throwable;

class PendingCheckoutReconciliation
{
    public function __construct(
        private CheckoutOrderReconciliationService $reconciliation,
    ) {}

    public function run(): array
    {
        $startedAt = hrtime(true);
        $summary = [
            'candidates' => 0,
            'reconciled' => 0,
            'already_reconciled' => 0,
            'pending' => 0,
            'ignored' => 0,
            'failed' => 0,
        ];

        if (! $this->enabled()) {
            return $this->finish($summary, $startedAt);
        }

        $operations = $this->candidates();
        $summary['candidates'] = $operations->count();

        foreach ($operations as $operation) {
            try {
                $result = $this->reconciliation->reconcile($operation);
                $bucket = match ($result->outcome) {
                    'reconciled' => 'reconciled',
                    'already_reconciled' => 'already_reconciled',
                    'not_accredited' => $result->orderStatus === 'created' ? 'pending' : 'ignored',
                    default => 'ignored',
                };
                $summary[$bucket]++;
            } catch (ProviderHttpFailure $error) {
                $summary['failed']++;
                $this->logFailure($operation, $error->publicCode());
            } catch (BillingFailure $error) {
                $summary['failed']++;
                $this->logFailure($operation, $this->safeCode($error->getMessage()));
            } catch (Throwable) {
                $summary['failed']++;
                $this->logFailure($operation, 'unexpected_failure');
            }
        }

        return $this->finish($summary, $startedAt);
    }

    private function enabled(): bool
    {
        return config('acerca.checkout_reconciliation.enabled') === true
            && in_array(config('mercadopago.environment'), ['sandbox', 'production'], true);
    }

    private function candidates(): Collection
    {
        $minAge = max(1, (int) config('acerca.checkout_reconciliation.min_age_minutes', 5));
        $maxAge = max(1, (int) config('acerca.checkout_reconciliation.max_age_days', 7));
        $batchSize = max(1, min(100, (int) config('acerca.checkout_reconciliation.batch_size', 25)));
        $environment = (string) config('mercadopago.environment');

        $query = BillingOperation::withoutGlobalScopes()
            ->with(['charge.payments'])
            ->where('kind', BillingOperation::KIND_CREATE_CHECKOUT)
            ->where('status', 'completed')
            ->where('provider', 'mercadopago')
            ->where('provider_environment', config('mercadopago.environment'))
            ->where('provider_account_id', (string) config('mercadopago.account_id'))
            ->whereHas('organization', fn ($query) => $query->where('is_active', true))
            ->whereNotNull('charge_id')
            ->whereNotNull('provider_resource_id')
            ->where('provider_resource_id', '!=', '')
            ->where(function ($query) use ($minAge, $maxAge) {
                $window = [now()->subDays($maxAge), now()->subMinutes($minAge)];
                $query->whereBetween('completed_at', $window)
                    ->orWhere(fn ($fallback) => $fallback
                        ->whereNull('completed_at')
                        ->whereBetween('updated_at', $window));
            })
            ->whereHas('charge', fn ($query) => $query
                ->whereNotIn('status', ['paid', 'cancelled'])
                ->whereRaw('charges.amount > COALESCE((SELECT SUM(payments.amount) FROM payments WHERE payments.charge_id = charges.id), 0) + COALESCE((SELECT SUM(charge_adjustments.amount) FROM charge_adjustments WHERE charge_adjustments.charge_id = charges.id), 0)'));

        if ($environment === 'sandbox') {
            $query->whereIn('organization_id', array_map('intval', config('mercadopago.sandbox_organization_ids', [])));
        }

        return $query
            ->orderByRaw('COALESCE(completed_at, updated_at) ASC')
            ->oldest('id')
            ->limit($batchSize)
            ->get();
    }

    private function logFailure(BillingOperation $operation, string $code): void
    {
        Log::warning('billing.checkout_reconciliation_operation', [
            'operation_id' => $operation->id,
            'charge_id' => $operation->charge_id,
            'provider_resource_id' => $operation->provider_resource_id,
            'result' => 'failed',
            'code' => $code,
        ]);
    }

    private function safeCode(string $code): string
    {
        return preg_match('/\A[a-z0-9_]{1,100}\z/', $code) === 1 ? $code : 'billing_failure';
    }

    private function finish(array $summary, int $startedAt): array
    {
        $summary['duration_ms'] = (int) round((hrtime(true) - $startedAt) / 1_000_000);
        Log::info('billing.checkout_reconciliation_batch', $summary);

        return $summary;
    }
}
