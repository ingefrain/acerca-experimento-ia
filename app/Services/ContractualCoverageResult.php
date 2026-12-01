<?php

namespace App\Services;

use Carbon\CarbonImmutable;

readonly class ContractualCoverageResult
{
    public function __construct(
        public bool $applied,
        public bool $alreadyApplied,
        public bool $extended,
        public bool $reactivated,
        public string $previousEffectiveStatus,
        public string $newEffectiveStatus,
        public CarbonImmutable $periodStart,
        public CarbonImmutable $periodEnd,
        public CarbonImmutable $graceEndsAt,
    ) {}
}
