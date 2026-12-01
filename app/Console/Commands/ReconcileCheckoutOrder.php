<?php

namespace App\Console\Commands;

use App\Billing\BillingFailure;
use App\Billing\CheckoutOrderReconciliationService;
use App\Billing\ProviderHttpFailure;
use App\Models\BillingOperation;
use Illuminate\Console\Command;

class ReconcileCheckoutOrder extends Command
{
    protected $signature = 'billing:reconcile-checkout {operation}';

    protected $description = 'Reconcilia una Checkout Order materializada usando exclusivamente su BillingOperation.';

    public function handle(CheckoutOrderReconciliationService $reconciliation): int
    {
        $operation = BillingOperation::withoutGlobalScopes()->find($this->argument('operation'));
        if (! $operation) {
            $this->error('result=correlation_failed code=operation_not_found');

            return self::FAILURE;
        }

        try {
            $result = $reconciliation->reconcile($operation);
            $this->line('result='.$result->outcome);
            $this->line('operation_id='.$result->operation->id);
            $this->line('provider_order_id='.$result->operation->provider_resource_id);
            $this->line('charge_id='.$result->charge->id);
            $this->line('payment_id='.($result->payment?->id ?? 'none'));
            $this->line('provider_payment_id='.($result->providerPaymentId ?? 'none'));

            return self::SUCCESS;
        } catch (ProviderHttpFailure $error) {
            $this->error('result=provider_failure code='.$error->publicCode());

            return self::FAILURE;
        } catch (BillingFailure $error) {
            $result = $error->getMessage() === 'provider_resource_missing' ? 'provider_resource_missing' : 'correlation_failed';
            $this->error('result='.$result.' code='.$error->getMessage());

            return self::FAILURE;
        }
    }
}
