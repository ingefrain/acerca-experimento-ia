<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

class CoveragePeriodCalculator
{
    public function end(CarbonImmutable $start, string $interval, CarbonImmutable $anchor): CarbonImmutable
    {
        return match ($interval) {
            'monthly' => $this->monthlyEnd($start, $anchor->day),
            'yearly' => $this->yearlyEnd($start, $anchor),
            default => throw ValidationException::withMessages(['charge' => 'El periodo de la suscripción no admite renovación contractual.']),
        };
    }

    private function monthlyEnd(CarbonImmutable $start, int $anchorDay): CarbonImmutable
    {
        $month = $start->startOfMonth()->addMonth();

        return $month->day(min($anchorDay, $month->daysInMonth))->setTimeFrom($start);
    }

    private function yearlyEnd(CarbonImmutable $start, CarbonImmutable $anchor): CarbonImmutable
    {
        $year = $start->year + 1;
        $month = CarbonImmutable::create($year, $anchor->month, 1, $start->hour, $start->minute, $start->second, $start->timezone);

        return $month->day(min($anchor->day, $month->daysInMonth))->setMicrosecond($start->microsecond);
    }
}
