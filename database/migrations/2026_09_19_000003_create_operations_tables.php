<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organization_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->text('note');
            $table->timestampsTz();
            $table->index(['organization_id', 'created_at']);
        });
        Schema::create('organization_followups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->date('due_date');
            $table->text('note');
            $table->timestampTz('completed_at')->nullable();
            $table->foreignId('completed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->index(['organization_id', 'completed_at', 'due_date'], 'followups_organization_due_index');
            $table->index(['completed_at', 'due_date']);
        });
        // Only explicit subscription state changes; other timeline entries already have source records.
        Schema::create('subscription_state_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subscription_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('from_status');
            $table->string('to_status');
            $table->timestampTz('created_at')->useCurrent();
            $table->index(['organization_id', 'created_at']);
        });
        Schema::table('analytics_events', fn (Blueprint $table) => $table->index(['organization_id', 'created_at'], 'analytics_operations_index'));
        Schema::table('leads', fn (Blueprint $table) => $table->index(['organization_id', 'created_at'], 'leads_operations_index'));
    }

    public function down(): void
    {
        Schema::table('leads', fn (Blueprint $table) => $table->dropIndex('leads_operations_index'));
        Schema::table('analytics_events', fn (Blueprint $table) => $table->dropIndex('analytics_operations_index'));
        Schema::dropIfExists('subscription_state_changes');
        Schema::dropIfExists('organization_followups');
        Schema::dropIfExists('organization_notes');
    }
};
