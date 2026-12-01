<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organizations', fn (Blueprint $table) => $table->dropColumn('setup_modules'));
    }

    public function down(): void
    {
        Schema::table('organizations', fn (Blueprint $table) => $table->jsonb('setup_modules')->nullable());
    }
};
