<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            $table->boolean('mercadopago_checkout_blocked')->default(false);
            $table->timestampTz('mercadopago_checkout_blocked_at')->nullable();
            $table->foreignId('mercadopago_checkout_blocked_by')->nullable()->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            $table->dropConstrainedForeignId('mercadopago_checkout_blocked_by');
            $table->dropColumn(['mercadopago_checkout_blocked', 'mercadopago_checkout_blocked_at']);
        });
    }
};
