<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('loyalty_bindings', function (Blueprint $table) {
            $table->text('confirmation_number')->nullable();
            $table->jsonb('confirmation_options')->nullable();
            $table->timestampTz('confirmation_failed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('loyalty_bindings', fn (Blueprint $table) => $table->dropColumn(['confirmation_number', 'confirmation_options', 'confirmation_failed_at']));
    }
};
