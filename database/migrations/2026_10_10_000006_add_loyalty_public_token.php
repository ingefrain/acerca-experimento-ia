<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('loyalty_customers', fn (Blueprint $table) => $table->string('public_token', 64)->nullable()->unique());
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE loyalty_customers ADD CONSTRAINT lcu_public_token_format CHECK (public_token IS NULL OR public_token ~ '^[0-9a-f]{64}$')");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE loyalty_customers DROP CONSTRAINT lcu_public_token_format');
        }
        Schema::table('loyalty_customers', function (Blueprint $table) {
            $table->dropUnique(['public_token']);
            $table->dropColumn('public_token');
        });
    }
};
