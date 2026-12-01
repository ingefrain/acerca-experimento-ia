<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employee_access_invitations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('identifier_id');
            $table->foreign(['organization_id', 'identifier_id'], 'eai_invitation_tenant_fk')->references(['organization_id','id'])->on('employee_access_identifiers')->restrictOnDelete();
            $table->foreignId('issuer_user_id')->constrained('users')->restrictOnDelete();
            $table->enum('channel', ['email','qr']);
            $table->rawColumn('revision', 'integer CHECK (revision > 0)');
            $table->string('token_hash', 64)->unique();
            $table->timestamp('identity_checked_at');
            $table->text('recipient')->nullable();
            $table->enum('delivery_status', ['not_sent','queued','provider_accepted','failed']);
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('expires_at');
            $table->timestamp('revoked_at')->nullable();
            $table->timestamp('used_at')->nullable();
            $table->foreignId('consumed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->rawColumn('status', "varchar(16) CHECK (status IN ('pending','consumed','revoked','expired') AND ((status = 'consumed' AND used_at IS NOT NULL AND consumed_by IS NOT NULL) OR (status <> 'consumed' AND used_at IS NULL AND consumed_by IS NULL)))");
            $table->timestamps();
            $table->unique(['identifier_id','revision']);
            $table->index(['organization_id','status','expires_at'], 'eai_invitation_list');
        });
        DB::statement("CREATE UNIQUE INDEX eai_pending_unique ON employee_access_invitations (identifier_id) WHERE status = 'pending'");
    }
    public function down(): void { Schema::dropIfExists('employee_access_invitations'); }
};
