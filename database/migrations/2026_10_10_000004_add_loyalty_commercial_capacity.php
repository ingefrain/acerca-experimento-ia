<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('loyalty_customers', function (Blueprint $table) {
            $table->boolean('is_active')->default(true);
            $table->index(['organization_id', 'is_active'], 'lc_active_capacity');
        });
        Schema::table('subscription_solutions', function (Blueprint $table) {
            $table->string('loyalty_tier', 16)->nullable();
            $table->timestampTz('loyalty_changed_period_start')->nullable();
            $table->timestampTz('loyalty_initialized_at')->nullable();
            $table->foreignId('loyalty_initialized_by')->nullable()->constrained('users')->nullOnDelete();
        });
        Schema::table('charges', function (Blueprint $table) {
            $table->decimal('loyalty_surcharge_snapshot', 12, 2)->default(0);
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE subscription_solutions ADD CONSTRAINT loyalty_tier_valid CHECK (loyalty_tier IS NULL OR loyalty_tier IN ('essential', 'business', 'unlimited'))");
            DB::statement('ALTER TABLE charges ADD CONSTRAINT loyalty_surcharge_valid CHECK (loyalty_surcharge_snapshot >= 0 AND (kind = \'subscription\' OR loyalty_surcharge_snapshot = 0))');
        }
    }

    public function down(): void
    {
        if (DB::table('subscription_solutions')->whereNotNull('loyalty_tier')->exists()
            || DB::table('charges')->where('loyalty_surcharge_snapshot', '>', 0)->exists()
            || DB::table('loyalty_customers')->where('is_active', false)->exists()) {
            throw new RuntimeException('Conserva las condiciones comerciales y los estados de consumidores antes de retirar esta migración.');
        }
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE subscription_solutions DROP CONSTRAINT loyalty_tier_valid');
            DB::statement('ALTER TABLE charges DROP CONSTRAINT loyalty_surcharge_valid');
        }
        Schema::table('charges', fn (Blueprint $table) => $table->dropColumn('loyalty_surcharge_snapshot'));
        Schema::table('subscription_solutions', function (Blueprint $table) {
            $table->dropForeign(['loyalty_initialized_by']);
            $table->dropColumn(['loyalty_tier', 'loyalty_changed_period_start', 'loyalty_initialized_at', 'loyalty_initialized_by']);
        });
        Schema::table('loyalty_customers', function (Blueprint $table) {
            $table->dropIndex('lc_active_capacity');
            $table->dropColumn('is_active');
        });
    }
};
