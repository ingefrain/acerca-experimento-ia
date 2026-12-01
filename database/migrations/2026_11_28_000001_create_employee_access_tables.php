<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $states = ['pending_acceptance', 'active', 'historical', 'withdrawn', 'security_revoked'];
        Schema::create('employee_access_managers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('authorized_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('authorized_at');
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
            $table->unique(['organization_id', 'user_id'], 'eam_org_user_unique');
            $table->index(['user_id', 'revoked_at', 'organization_id'], 'eam_user_access');
        });
        Schema::create('employee_access_grants', function (Blueprint $table) use ($states) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('updated_by')->constrained('users')->restrictOnDelete();
            $table->enum('status', $states);
            $table->rawColumn('revision', 'integer CHECK (revision > 0)')->default(1);
            $table->timestamp('accepted_at')->nullable();
            // Portable CHECKs are also exercised in SQLite, not just PostgreSQL.
            $table->rawColumn('accepted_revision', "integer CHECK (
                ((accepted_revision IS NULL AND accepted_at IS NULL) OR
                 (accepted_revision IS NOT NULL AND accepted_at IS NOT NULL AND accepted_revision > 0 AND accepted_revision <= revision))
                AND (status NOT IN ('active','historical') OR accepted_revision IS NOT NULL)
                AND (status <> 'pending_acceptance' OR accepted_revision IS NULL)
            )")->nullable();
            $table->timestamp('state_changed_at');
            $table->timestamps();
            $table->unique(['organization_id', 'user_id'], 'eag_org_user_unique');
            $table->unique(['organization_id', 'id'], 'eag_org_id_unique');
            $table->index(['user_id', 'status', 'organization_id'], 'eag_user_access');
            $table->index(['organization_id', 'status', 'id'], 'eag_org_status');
        });
        Schema::create('employee_access_events', function (Blueprint $table) use ($states) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('grant_id');
            $table->foreign(['organization_id', 'grant_id'], 'eae_grant_tenant_fk')
                ->references(['organization_id', 'id'])->on('employee_access_grants')->restrictOnDelete();
            $table->foreignId('actor_user_id')->constrained('users')->restrictOnDelete();
            $table->rawColumn('revision', 'integer CHECK (revision > 0)');
            $table->enum('from_status', $states)->nullable();
            $table->enum('to_status', $states);
            $table->string('reason_code', 40);
            $table->timestamp('created_at');
            $table->unique(['grant_id', 'revision'], 'eae_grant_revision_unique');
            $table->index(['organization_id', 'created_at', 'id'], 'eae_org_time');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_access_events');
        Schema::dropIfExists('employee_access_grants');
        Schema::dropIfExists('employee_access_managers');
    }
};
