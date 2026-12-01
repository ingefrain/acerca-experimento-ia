<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('loyalty_visits', function (Blueprint $table) {
            $table->unique(['organization_id', 'id'], 'lv_request_tenant_id');
        });
        Schema::create('loyalty_visit_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('loyalty_customer_id');
            $table->uuid('idempotency_key');
            // Private server-generated operation key, separate from caller-controlled keys.
            $table->uuid('visit_key')->unique();
            $table->string('status', 16)->default('pending');
            $table->timestampTz('expires_at');
            $table->timestampTz('resolved_at')->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('loyalty_visit_id')->nullable()->unique();
            $table->timestampsTz();
            $table->unique(['organization_id', 'idempotency_key'], 'lvr_operation');
            $table->index(['organization_id', 'loyalty_customer_id', 'created_at'], 'lvr_frequency');
            $table->index(['organization_id', 'status', 'expires_at'], 'lvr_expiration');
            $table->foreign(['organization_id', 'loyalty_customer_id'], 'lvr_customer')
                ->references(['organization_id', 'id'])->on('loyalty_customers')->restrictOnDelete();
            $table->foreign(['organization_id', 'loyalty_visit_id'], 'lvr_visit')
                ->references(['organization_id', 'id'])->on('loyalty_visits')->restrictOnDelete();
        });
        DB::statement("CREATE UNIQUE INDEX lvr_one_pending ON loyalty_visit_requests (organization_id, loyalty_customer_id) WHERE status = 'pending'");
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE loyalty_visit_requests ADD CONSTRAINT lvr_state CHECK (
                created_at IS NOT NULL AND expires_at = created_at + interval '10 minutes' AND (
                    (status = 'pending' AND resolved_at IS NULL AND resolved_by IS NULL AND loyalty_visit_id IS NULL)
                    OR (status = 'approved' AND resolved_at IS NOT NULL AND resolved_at >= created_at AND resolved_at < expires_at AND resolved_by IS NOT NULL AND loyalty_visit_id IS NOT NULL)
                    OR (status = 'rejected' AND resolved_at IS NOT NULL AND resolved_at >= created_at AND resolved_at < expires_at AND resolved_by IS NOT NULL AND loyalty_visit_id IS NULL)
                    OR (status = 'expired' AND resolved_at IS NOT NULL AND resolved_at >= expires_at AND resolved_by IS NULL AND loyalty_visit_id IS NULL)
                ))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('loyalty_visit_requests');
        Schema::table('loyalty_visits', fn (Blueprint $table) => $table->dropUnique('lv_request_tenant_id'));
    }
};
