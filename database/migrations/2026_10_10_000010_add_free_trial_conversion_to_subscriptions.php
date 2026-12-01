<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // ALTER ADD preserves SQLite's existing partial unique indexes too.
        DB::statement('ALTER TABLE subscriptions ADD COLUMN is_free_trial BOOLEAN NOT NULL DEFAULT false');
        DB::statement('ALTER TABLE subscriptions ADD COLUMN trial_subscription_id BIGINT NULL REFERENCES subscriptions(id) ON DELETE RESTRICT');
        DB::statement('CREATE UNIQUE INDEX subscriptions_trial_conversion_unique ON subscriptions (trial_subscription_id) WHERE trial_subscription_id IS NOT NULL');
        DB::statement('CREATE UNIQUE INDEX subscriptions_one_free_trial ON subscriptions (organization_id) WHERE is_free_trial = '.(DB::getDriverName() === 'pgsql' ? 'true' : '1'));
    }

    public function down(): void
    {
        if (DB::table('subscriptions')->where('is_free_trial', true)->orWhereNotNull('trial_subscription_id')->exists()) {
            throw new RuntimeException('Trial history must be preserved; rollback refused.');
        }
        DB::statement('DROP INDEX subscriptions_one_free_trial');
        DB::statement('DROP INDEX subscriptions_trial_conversion_unique');
        DB::statement('ALTER TABLE subscriptions DROP COLUMN trial_subscription_id');
        DB::statement('ALTER TABLE subscriptions DROP COLUMN is_free_trial');
    }
};
