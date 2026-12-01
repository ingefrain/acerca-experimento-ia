<?php

namespace App\Services;

use App\Models\Charge;
use App\Models\Payment;
use Carbon\CarbonImmutable;

readonly class ManualPaymentResult
{
    public function __construct(
        public Payment $payment,
        public Charge $charge,
        public int $balanceCents,
        public bool $contractual,
        public ?CarbonImmutable $coveredThrough = null,
        public ?ContractualCoverageResult $coverage = null,
    ) {}
}
