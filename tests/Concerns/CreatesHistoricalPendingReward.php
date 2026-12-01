<?php

namespace Tests\Concerns;

use App\Models\LoyaltyReward;

trait CreatesHistoricalPendingReward
{
    // Test-only conversion of a freshly generated fixture to the legacy pending
    // state. Current visits must continue to auto-redeem in production.
    protected function historicalPending(LoyaltyReward $reward): LoyaltyReward
    {
        $reward->update(['redeemed_at' => null, 'redeemed_by' => null, 'redemption_idempotency_key' => null]);

        return $reward->refresh();
    }
}
