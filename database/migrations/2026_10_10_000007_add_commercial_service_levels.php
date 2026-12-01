<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('commercial_service_levels', function (Blueprint $table) {
            $table->id();
            $table->foreignId('commercial_solution_id')->constrained()->restrictOnDelete();
            $table->string('key', 40);
            $table->string('name', 100);
            $table->string('metric', 100);
            $table->unsignedInteger('capacity')->nullable();
            $table->decimal('monthly_price', 12, 2);
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
            $table->unique(['commercial_solution_id', 'key']);
        });
        Schema::table('subscription_solutions', function (Blueprint $table) {
            $table->decimal('loyalty_included_price', 12, 2)->nullable();
            $table->decimal('loyalty_supplement', 12, 2)->nullable();
        });
        // Preserve the prices agreed before the editable catalogue existed.
        $id = DB::table('commercial_solutions')->where('slug', 'loyalty')->value('id');
        if ($id) {
            foreach (DB::table('subscription_solutions')->where('commercial_solution_id', $id)->get() as $row) {
                $limits = json_decode($row->limits, true);
                if (! array_key_exists('active_customers', $limits ?? [])) { continue; }
                $included = match ($limits['active_customers']) { 500 => 99, 1000 => 149, null => 249, default => null };
                if ($included === null) { continue; }
                $selected = match ($row->loyalty_tier) { 'essential' => 99, 'business' => 149, 'unlimited' => 249, default => $included };
                DB::table('subscription_solutions')->where('id', $row->id)->update([
                    'loyalty_included_price' => $included, 'loyalty_supplement' => max(0, $selected - $included),
                ]);
            }
        }
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE commercial_service_levels ADD CONSTRAINT service_level_price_valid CHECK (monthly_price >= 0 AND (capacity IS NULL OR capacity > 0))');
            DB::statement('ALTER TABLE subscription_solutions ADD CONSTRAINT loyalty_agreed_price_valid CHECK ((loyalty_included_price IS NULL AND loyalty_supplement IS NULL) OR (loyalty_included_price IS NOT NULL AND loyalty_supplement IS NOT NULL AND loyalty_included_price >= 0 AND loyalty_supplement >= 0))');
        }
    }

    public function down(): void
    {
        if (DB::table('subscription_solutions')->whereNotNull('loyalty_included_price')->exists()) {
            throw new RuntimeException('Conserva los precios comerciales acordados antes de retirar esta migración.');
        }
        if (DB::getDriverName() === 'pgsql') { DB::statement('ALTER TABLE subscription_solutions DROP CONSTRAINT loyalty_agreed_price_valid'); }
        Schema::table('subscription_solutions', fn (Blueprint $table) => $table->dropColumn(['loyalty_included_price', 'loyalty_supplement']));
        Schema::dropIfExists('commercial_service_levels');
    }
};
