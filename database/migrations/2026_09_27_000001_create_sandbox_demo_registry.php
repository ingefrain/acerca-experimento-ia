<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sandbox_demo_runs', function (Blueprint $table) {
            $table->id();
            $table->string('dataset');
            $table->unsignedInteger('version');
            $table->date('base_date');
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->string('status');
            $table->string('plan_hash', 64);
            $table->string('manifest_hash', 64);
            $table->json('summary');
            $table->timestamps();
        });
        Schema::create('sandbox_demo_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('run_id')->constrained('sandbox_demo_runs')->restrictOnDelete();
            $table->string('table_name');
            $table->json('row_key');
            $table->string('identity_hash', 64)->unique();
            $table->string('logical_key');
            $table->string('fingerprint', 64);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sandbox_demo_records');
        Schema::dropIfExists('sandbox_demo_runs');
    }
};
