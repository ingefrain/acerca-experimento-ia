<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            $table->boolean('is_permanent_demo')->default(false);
        });
    }

    public function down(): void
    {
        if (\Illuminate\Support\Facades\DB::table('organizations')->where('is_permanent_demo', true)->exists()) {
            throw new RuntimeException('Existen demos permanentes; no se puede retirar su protección de cobros.');
        }
        Schema::table('organizations', fn (Blueprint $table) => $table->dropColumn('is_permanent_demo'));
    }
};
