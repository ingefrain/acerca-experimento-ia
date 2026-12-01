<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('legal_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('scope_key');
            $table->string('type', 40);
            $table->string('title');
            $table->unsignedInteger('version');
            $table->text('content');
            $table->string('external_url', 2048)->nullable();
            $table->string('responsible_name')->nullable();
            $table->string('privacy_email')->nullable();
            $table->string('status', 20)->default('draft');
            $table->timestampTz('effective_at');
            $table->timestampTz('published_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->unique(['scope_key', 'type', 'version']);
            $table->index(['organization_id', 'type', 'status', 'effective_at']);
        });
        Schema::create('legal_acceptances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('organization_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('lead_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('document_id')->constrained('legal_documents')->restrictOnDelete();
            $table->string('kind', 40);
            $table->timestampTz('occurred_at');
            $table->timestampTz('accepted_at')->nullable();
            $table->string('source', 60);
            $table->jsonb('metadata')->nullable();
            $table->timestampsTz();
            $table->index(['user_id', 'document_id', 'kind']);
        });
        Schema::create('privacy_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('organization_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('requester_name');
            $table->string('requester_email');
            $table->string('type', 30);
            $table->text('description');
            $table->string('status', 30)->default('received');
            $table->text('resolution_notes')->nullable();
            $table->timestampTz('requested_at');
            $table->timestampTz('resolved_at')->nullable();
            $table->timestampsTz();
            $table->index(['organization_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('privacy_requests');
        Schema::dropIfExists('legal_acceptances');
        Schema::dropIfExists('legal_documents');
    }
};
