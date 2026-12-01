<?php

namespace Tests\Unit;

use App\Services\Money;
use PHPUnit\Framework\TestCase;

class MoneyPrecisionTest extends TestCase
{
    public function test_sign_and_cents_are_preserved_without_float_rounding(): void
    {
        foreach (['-0.01' => -1, '-1.25' => -125, '0.01' => 1, '1.2' => 120, '9999999999.99' => 999999999999] as $amount => $expected) {
            $this->assertSame($expected, Money::cents($amount));
        }
    }

    public function test_ambiguous_precision_and_overflow_are_rejected(): void
    {
        foreach (['0.001', '1e3', '1,00', 'not-money', '9999999999999999999999999'] as $amount) {
            try {
                Money::cents($amount);
                $this->fail('Accepted '.$amount);
            } catch (\InvalidArgumentException $e) {
                $this->assertNotEmpty($e->getMessage());
            }
        }
    }
}
