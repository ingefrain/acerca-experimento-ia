<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            $table->boolean('requires_customer_confirmation')->default(false);
        });
        Schema::table('appointments', function (Blueprint $table) {
            $table->boolean('requires_customer_confirmation')->default(false);
            $table->timestamp('customer_confirmed_at')->nullable();
            $table->string('confirmation_token_hash', 64)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('appointments', fn (Blueprint $table) => $table->dropColumn(['requires_customer_confirmation', 'customer_confirmed_at', 'confirmation_token_hash']));
        Schema::table('organizations', fn (Blueprint $table) => $table->dropColumn('requires_customer_confirmation'));
    }
};
