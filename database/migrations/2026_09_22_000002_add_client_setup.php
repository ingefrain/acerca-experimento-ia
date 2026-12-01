<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            $table->jsonb('setup_modules')->nullable();
            $table->jsonb('setup_verifications')->nullable();
            $table->timestampTz('setup_completed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('organizations', fn (Blueprint $table) => $table->dropColumn(['setup_modules', 'setup_verifications', 'setup_completed_at']));
    }
};
