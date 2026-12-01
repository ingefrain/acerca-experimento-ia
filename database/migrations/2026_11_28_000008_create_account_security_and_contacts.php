<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('account_security_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('organization_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('action', 48);
            $table->foreignId('case_id')->nullable()->constrained('account_recovery_cases')->restrictOnDelete();
            $table->foreignId('challenge_id')->nullable()->constrained('identity_challenges')->restrictOnDelete();
            $table->foreignId('invitation_id')->nullable()->constrained('employee_access_invitations')->restrictOnDelete();
            $table->string('result',24)->default('confirmed');
            $table->timestamp('created_at');
            $table->index(['user_id','created_at']);
            $table->index(['organization_id','created_at']);
        });
        Schema::create('user_contact_points', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->enum('kind', ['role_email','phone']);
            $table->text('value');
            $table->timestamps();
            $table->unique(['user_id','kind']);
        });
    }
    public function down(): void { Schema::dropIfExists('user_contact_points'); Schema::dropIfExists('account_security_events'); }
};
