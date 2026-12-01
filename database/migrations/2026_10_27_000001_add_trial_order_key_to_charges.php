<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('charges', fn (Blueprint $table) => $table->string('trial_order_key', 64)->nullable()->unique());
    }
    public function down(): void
    {
        if (\Illuminate\Support\Facades\DB::table('charges')->whereNotNull('trial_order_key')->exists()) {
            throw new RuntimeException('Issued trial-order idempotency history must be preserved.');
        }
        Schema::table('charges', function (Blueprint $table) {
            $table->dropUnique(['trial_order_key']);
            $table->dropColumn('trial_order_key');
        });
    }
};
