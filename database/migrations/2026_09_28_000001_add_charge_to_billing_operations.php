<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('billing_operations', function (Blueprint $table) {
            $table->foreignId('charge_id')->nullable()->after('organization_id')->constrained()->restrictOnDelete();
            $table->index(['charge_id', 'kind', 'status'], 'billing_operations_charge_kind_status_index');
        });
        DB::statement("CREATE UNIQUE INDEX billing_operations_active_checkout_unique ON billing_operations (charge_id) WHERE charge_id IS NOT NULL AND kind = 'create_checkout' AND status IN ('pending', 'processing', 'uncertain')");
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS billing_operations_active_checkout_unique');
        Schema::table('billing_operations', function (Blueprint $table) {
            $table->dropIndex('billing_operations_charge_kind_status_index');
            $table->dropConstrainedForeignId('charge_id');
        });
    }
};
