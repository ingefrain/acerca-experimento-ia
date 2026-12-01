<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // SQLite's table rebuild would lose the WHERE clauses of existing partial indexes.
        if (Schema::getConnection()->getDriverName() === 'sqlite') {
            Schema::getConnection()->statement('ALTER TABLE subscriptions ADD COLUMN trial_offer_plan_id INTEGER NULL REFERENCES plans(id) ON DELETE RESTRICT');
            Schema::getConnection()->statement('ALTER TABLE subscriptions ADD COLUMN trial_offer_revision INTEGER NULL');
            return;
        }
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->foreignId('trial_offer_plan_id')->nullable()->constrained('plans')->restrictOnDelete();
            $table->unsignedInteger('trial_offer_revision')->nullable();
        });
    }

    public function down(): void
    {
        if (\Illuminate\Support\Facades\DB::table('subscriptions')->whereNotNull('trial_offer_plan_id')->exists()) {
            throw new RuntimeException('Trial offer history must be preserved.');
        }
        if (Schema::getConnection()->getDriverName() === 'sqlite') {
            Schema::getConnection()->statement('ALTER TABLE subscriptions DROP COLUMN trial_offer_plan_id');
            Schema::getConnection()->statement('ALTER TABLE subscriptions DROP COLUMN trial_offer_revision');
            return;
        }
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->dropForeign(['trial_offer_plan_id']);
            $table->dropColumn(['trial_offer_plan_id', 'trial_offer_revision']);
        });
    }
};
