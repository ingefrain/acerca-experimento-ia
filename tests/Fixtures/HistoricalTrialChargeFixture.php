<?php
namespace Tests\Fixtures;

use App\Models\Subscription;
use App\Models\Charge;

/** Historical order predating debt-free intentions; never called by application code. */
final class HistoricalTrialChargeFixture
{
    public static function create(Subscription $selection): Charge
    {
        return $selection->charges()->first() ?? $selection->charges()->create([
            'organization_id' => $selection->organization_id, 'kind' => 'subscription',
            'amount' => $selection->amount, 'currency' => 'MXN', 'due_date' => now(),
            'status' => 'pending', 'concept' => 'Historical trial order fixture',
        ]);
    }
}
