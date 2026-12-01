<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('loyalty_programs', function (Blueprint $table) {
            $table->string('name', 100)->default('Clientes frecuentes');
            $table->string('primary_color', 7)->default('#7C3AED');
        });
    }

    public function down(): void
    {
        Schema::table('loyalty_programs', fn (Blueprint $table) => $table->dropColumn(['name', 'primary_color']));
    }
};
