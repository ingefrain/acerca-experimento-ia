<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('DROP INDEX subscriptions_trial_conversion_unique');
        DB::statement("CREATE UNIQUE INDEX subscriptions_trial_conversion_unique ON subscriptions (trial_subscription_id) WHERE trial_subscription_id IS NOT NULL AND status <> 'cancelled'");
    }

    public function down(): void
    {
        if (DB::table('subscriptions')->whereNotNull('trial_subscription_id')->select('trial_subscription_id')->groupBy('trial_subscription_id')->havingRaw('count(*) > 1')->exists()) {
            throw new RuntimeException('Conversion history must be preserved; rollback refused.');
        }
        DB::statement('DROP INDEX subscriptions_trial_conversion_unique');
        DB::statement('CREATE UNIQUE INDEX subscriptions_trial_conversion_unique ON subscriptions (trial_subscription_id) WHERE trial_subscription_id IS NOT NULL');
    }
};
