<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('seller_cards', fn (Blueprint $t) => $t->text('destination_url')->nullable());
    }

    public function down(): void
    {
        if (DB::table('seller_cards')->whereNotNull('destination_url')->exists()) {
            throw new RuntimeException('Existen tarjetas con destino externo.');
        }
        Schema::table('seller_cards', fn (Blueprint $t) => $t->dropColumn('destination_url'));
    }
};
