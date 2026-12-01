<?php

namespace Tests\Fixtures;

use App\Models\{Organization, Plan};
use App\Services\FreeTrial;
use Illuminate\Support\Facades\DB;

/** Represents pre-offer trials; never used by application or seeders. */
class HistoricalTrialFixture
{
    public static function start(Organization $organization): \App\Models\Subscription
    {
        $legacy = app(FreeTrial::class)->initializeOffer();
        $offer = Plan::firstOrCreate(['slug' => 'historical-trial-fixture'], ['name' => 'Historical fixture',
            'price' => 1, 'currency' => 'MXN', 'billing_interval' => 'monthly', 'is_active' => true]);
        if (! $offer->solutions()->exists()) {
            foreach ($legacy->solutions as $row) $offer->solutions()->create(['commercial_solution_id' => $row->commercial_solution_id, 'limits' => (array) $row->limits]);
        }
        $trial = app(FreeTrial::class)->start($organization, $offer->id);
        $trial->forceFill(['trial_offer_plan_id' => null, 'trial_offer_revision' => null])->save();
        DB::table('organization_notes')->where('organization_id', $organization->id)->where('note', 'like', 'Oferta de prueba: %')->delete();
        return $trial->refresh();
    }
}
