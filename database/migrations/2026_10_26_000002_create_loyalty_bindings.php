<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('loyalty_bindings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->uuid('idempotency_key');
            $table->string('browser_hash', 64);
            $table->string('ip_hash', 64)->nullable();
            $table->string('display_code', 8)->unique();
            $table->text('proposed_name')->nullable();
            $table->text('proposed_phone')->nullable();
            $table->jsonb('privacy_evidence');
            $table->jsonb('privacy_history');
            $table->string('status', 16)->default('pending');
            $table->string('operation', 16)->nullable();
            $table->foreignId('loyalty_customer_id')->nullable();
            $table->foreign(['organization_id', 'loyalty_customer_id'])->references(['organization_id', 'id'])->on('loyalty_customers')->restrictOnDelete();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('resolved_at')->nullable();
            $table->timestampTz('expires_at');
            $table->timestampTz('consumed_at')->nullable();
            $table->timestampTz('access_expires_at')->nullable();
            $table->timestampTz('revoked_at')->nullable();
            $table->timestampTz('purged_at')->nullable();
            $table->timestampsTz();
            $table->unique(['organization_id', 'browser_hash', 'idempotency_key'], 'lb_retry');
            $table->index(['organization_id', 'status', 'expires_at'], 'lb_pending');
            $table->index(['organization_id', 'created_at'], 'lb_frequency');
        });
        DB::statement("CREATE UNIQUE INDEX lb_one_browser_pending ON loyalty_bindings (organization_id, browser_hash) WHERE status IN ('pending','authorized')");
        $stateRule = "
            expires_at = created_at + interval '10 minutes' AND (
            (status = 'pending' AND resolved_at IS NULL AND resolved_by IS NULL AND loyalty_customer_id IS NULL AND consumed_at IS NULL)
            OR (status = 'rejected' AND resolved_at IS NOT NULL AND resolved_by IS NOT NULL AND loyalty_customer_id IS NULL AND consumed_at IS NULL)
            OR (status = 'authorized' AND resolved_at IS NOT NULL AND resolved_by IS NOT NULL AND loyalty_customer_id IS NOT NULL AND consumed_at IS NULL)
            OR (status = 'consumed' AND resolved_at IS NOT NULL AND resolved_by IS NOT NULL AND loyalty_customer_id IS NOT NULL AND consumed_at IS NOT NULL AND access_expires_at IS NOT NULL)
            OR (status = 'expired' AND consumed_at IS NULL))";
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE loyalty_bindings ADD CONSTRAINT lb_state CHECK ('.$stateRule.')');
        } elseif (DB::getDriverName() === 'sqlite') {
            $portable = "datetime(NEW.expires_at) = datetime(NEW.created_at, '+10 minutes') AND (
                (NEW.status = 'pending' AND NEW.resolved_at IS NULL AND NEW.resolved_by IS NULL AND NEW.loyalty_customer_id IS NULL AND NEW.consumed_at IS NULL)
                OR (NEW.status = 'rejected' AND NEW.resolved_at IS NOT NULL AND NEW.resolved_by IS NOT NULL AND NEW.loyalty_customer_id IS NULL AND NEW.consumed_at IS NULL)
                OR (NEW.status = 'authorized' AND NEW.resolved_at IS NOT NULL AND NEW.resolved_by IS NOT NULL AND NEW.loyalty_customer_id IS NOT NULL AND NEW.consumed_at IS NULL)
                OR (NEW.status = 'consumed' AND NEW.resolved_at IS NOT NULL AND NEW.resolved_by IS NOT NULL AND NEW.loyalty_customer_id IS NOT NULL AND NEW.consumed_at IS NOT NULL AND NEW.access_expires_at IS NOT NULL)
                OR (NEW.status = 'expired' AND NEW.consumed_at IS NULL))";
            DB::statement("CREATE TRIGGER lb_state_insert BEFORE INSERT ON loyalty_bindings WHEN NOT ($portable) BEGIN SELECT RAISE(ABORT, 'lb_state'); END");
            DB::statement("CREATE TRIGGER lb_state_update BEFORE UPDATE ON loyalty_bindings WHEN NOT ($portable) BEGIN SELECT RAISE(ABORT, 'lb_state'); END");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('loyalty_bindings');
    }
};
