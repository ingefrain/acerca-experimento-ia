<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('support_requests', function (Blueprint $table) {
            $table->id();
            $table->ulid('folio')->unique();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('contact_email')->nullable();
            $table->json('commercial_context');
            $table->enum('type', ['question', 'problem', 'suggestion', 'complaint']);
            $table->enum('area', ['system', 'appointments', 'loyalty', 'microsites', 'products', 'billing', 'account', 'other']);
            $table->string('subject', 160);
            $table->text('description');
            $table->string('origin_path', 255);
            $table->enum('status', ['open', 'in_progress', 'resolved'])->default('open');
            $table->string('submission_key', 64);
            $table->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('status_changed_at')->nullable();
            $table->timestampsTz();
            $table->unique(['organization_id', 'user_id', 'submission_key'], 'support_submission_once');
            $table->index(['organization_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('support_requests');
    }
};
