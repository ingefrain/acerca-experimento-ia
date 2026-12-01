<?php

namespace App\Billing;

use App\Models\BillingOperation;
use App\Models\Charge;
use App\Models\Payment;

readonly class CheckoutOrderReconciliationResult
{
    public function __construct(
        public string $outcome,
        public BillingOperation $operation,
        public Charge $charge,
        public ?Payment $payment,
        public string $orderStatus,
        public ?string $orderStatusDetail,
        public ?string $providerPaymentId,
        public ?string $providerPaymentStatus,
    ) {}
}
