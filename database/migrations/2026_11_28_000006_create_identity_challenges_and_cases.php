<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('account_recovery_cases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('organization_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $table->enum('kind', ['supervised','independent']);
            $table->enum('status', ['needs_independent_evidence','verified','approved','consumed','revoked']);
            $table->string('evidence_method', 40)->nullable();
            $table->foreignId('reviewer_one')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('reviewer_two')->nullable()->constrained('users')->restrictOnDelete();
            $table->rawColumn('revision', 'integer CHECK (revision > 0)')->default(1);
            $table->timestamp('expires_at');
            $table->timestamps();
            $table->unique(['user_id','id'], 'arc_user_id_unique');
            $table->index(['user_id','status']);
        });
        Schema::create('identity_challenges', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->enum('purpose', ['verify_email','recover_email','recover_qr']);
            $table->string('token_hash',64)->unique();
            $table->text('destination')->nullable();
            $table->rawColumn('case_id', "bigint CHECK (purpose <> 'recover_qr' OR case_id IS NOT NULL)")->nullable();
            $table->foreign(['user_id','case_id'], 'identity_case_user_fk')->references(['user_id','id'])->on('account_recovery_cases')->restrictOnDelete();
            $table->rawColumn('credential_version', 'integer CHECK (credential_version > 0)');
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('expires_at');
            $table->timestamp('used_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
            $table->index(['user_id','purpose','expires_at'], 'identity_challenge_lookup');
        });
    }
    public function down(): void { Schema::dropIfExists('identity_challenges'); Schema::dropIfExists('account_recovery_cases'); }
};
