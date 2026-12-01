<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('commercial_solutions', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('commercial_layer', 30);
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        Schema::create('plan_solutions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plan_id')->constrained()->cascadeOnDelete();
            $table->foreignId('commercial_solution_id')->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('limits_schema_version')->default(1);
            $table->jsonb('limits')->default('{}');
            $table->timestamps();
            $table->unique(['plan_id', 'commercial_solution_id']);
        });
        Schema::create('subscription_solutions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('subscription_id')->constrained()->restrictOnDelete();
            $table->foreignId('commercial_solution_id')->constrained()->restrictOnDelete();
            $table->string('solution_name_snapshot');
            $table->unsignedSmallInteger('limits_schema_version')->default(1);
            $table->jsonb('limits')->default('{}');
            $table->timestamps();
            $table->unique(['subscription_id', 'commercial_solution_id']);
        });
        $this->alterSubscriptions(function (Blueprint $table) {
            $table->timestampTz('commercial_terms_confirmed_at')->nullable();
            $table->foreignId('commercial_terms_confirmed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('usage_timezone')->nullable();
        });
    }

    public function down(): void
    {
        $this->alterSubscriptions(function (Blueprint $table) {
            $table->dropConstrainedForeignId('commercial_terms_confirmed_by');
            $table->dropColumn(['commercial_terms_confirmed_at', 'usage_timezone']);
        });
        Schema::dropIfExists('subscription_solutions');
        Schema::dropIfExists('plan_solutions');
        Schema::dropIfExists('commercial_solutions');
    }

    private function alterSubscriptions(Closure $change): void
    {
        // SQLite rebuilds for foreign keys; preserve partial predicates AND expressions.
        $indexes = DB::getDriverName() === 'sqlite'
            ? DB::select("SELECT name, sql FROM sqlite_master WHERE type = 'index' AND tbl_name = 'subscriptions' AND sql IS NOT NULL") : [];
        foreach ($indexes as $index) {
            DB::statement('DROP INDEX "'.str_replace('"', '""', $index->name).'"');
        }
        Schema::table('subscriptions', $change);
        foreach ($indexes as $index) {
            DB::statement($index->sql);
        }
    }
};
