<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private function scope(Blueprint $table, bool $nullable = false): void
    {
        $table->string('provider', 32)->nullable($nullable);
        $table->string('provider_environment', 16)->nullable($nullable);
        $table->string('provider_account_id', 100)->nullable();
    }

    public function up(): void
    {
        Schema::create('billing_plan_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plan_id')->constrained()->restrictOnDelete();
            $this->scope($table);
            $table->string('provider_plan_id', 100);
            $table->unsignedInteger('version');
            $table->decimal('amount', 12, 2);
            $table->string('currency', 3);
            $table->string('billing_interval', 16);
            $table->unsignedSmallInteger('trial_days')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->string('billing_mode', 16)->default('manual');
            $this->scope($table, true);
            $table->foreignId('provider_plan_version_id')->nullable()->constrained('billing_plan_versions')->restrictOnDelete();
            $table->string('provider_subscription_id', 100)->nullable();
            $table->string('provider_status', 32)->nullable();
            $table->uuid('external_reference')->nullable();
            foreach (['provider_updated_at', 'provider_next_payment_at', 'paid_through', 'trial_ends_at', 'grace_ends_at', 'cancel_requested_at', 'cancelled_at', 'last_synced_at'] as $column) {
                $table->timestampTz($column)->nullable();
            }
            $table->boolean('cancel_at_period_end')->default(false);
        });
        $this->restoreSqliteCurrentIndex();
        Schema::table('charges', function (Blueprint $table) {
            $table->string('kind', 16)->default('manual');
            $this->scope($table, true);
            $table->timestampTz('period_start')->nullable();
            $table->timestampTz('period_end')->nullable();
            $table->string('provider_invoice_id', 100)->nullable();
            $table->string('provider_invoice_status', 32)->nullable();
            $table->timestampTz('provider_updated_at')->nullable();
        });
        Schema::table('payments', function (Blueprint $table) {
            $table->string('origin', 16)->default('manual');
            $this->scope($table, true);
            $table->string('provider_payment_id', 100)->nullable();
            $table->string('provider_status', 32)->nullable();
            $table->timestampTz('provider_updated_at')->nullable();
        });
        Schema::create('billing_operations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            // Plan synchronization is global and has no organization.
            $table->foreignId('organization_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('subscription_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('billing_plan_version_id')->nullable()->constrained()->restrictOnDelete();
            $this->scope($table);
            $table->string('kind', 32);
            $table->string('status', 32)->default('pending');
            $table->string('idempotency_key', 64)->unique();
            $table->string('provider_resource_id', 100)->nullable();
            $table->jsonb('request_data');
            $table->unsignedInteger('attempts')->default(0);
            $table->timestampTz('next_attempt_at')->nullable();
            $table->string('last_error')->nullable();
            $table->timestampTz('completed_at')->nullable();
            $table->timestamps();
            $table->index(['organization_id', 'kind', 'status']);
        });
        Schema::create('billing_events', function (Blueprint $table) {
            $table->id();
            $this->scope($table);
            $table->foreignId('organization_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('provider_event_id', 100)->nullable();
            $table->string('deduplication_key', 64)->unique();
            $table->string('topic', 64);
            $table->string('action', 100)->nullable();
            $table->string('resource_id', 100);
            $table->jsonb('payload');
            $table->string('status', 16)->default('received');
            $table->unsignedInteger('attempts')->default(0);
            $table->timestampTz('available_at');
            $table->string('last_error')->nullable();
            $table->timestampTz('received_at');
            $table->timestampTz('processed_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'available_at']);
        });
        // COALESCE also closes the NULL-account loophole on PostgreSQL 14.
        $scope = "provider, provider_environment, COALESCE(provider_account_id, '')";
        foreach (['billing_plan_versions' => 'provider_plan_id', 'subscriptions' => 'provider_subscription_id', 'charges' => 'provider_invoice_id', 'payments' => 'provider_payment_id'] as $table => $column) {
            DB::statement("CREATE UNIQUE INDEX {$table}_remote_unique ON {$table} ({$scope}, {$column}) WHERE {$column} IS NOT NULL");
        }
        DB::statement("CREATE UNIQUE INDEX billing_plan_versions_number_unique ON billing_plan_versions (plan_id, {$scope}, version)");
        DB::statement("CREATE UNIQUE INDEX billing_plan_versions_active_unique ON billing_plan_versions (plan_id, {$scope}) WHERE is_active = true");
        DB::statement("CREATE UNIQUE INDEX charges_subscription_period_unique ON charges (subscription_id, period_start) WHERE kind = 'subscription' AND period_start IS NOT NULL");
    }

    public function down(): void
    {
        Schema::dropIfExists('billing_events');
        Schema::dropIfExists('billing_operations');
        foreach (['payments', 'charges', 'subscriptions'] as $table) {
            DB::statement("DROP INDEX {$table}_remote_unique");
        }
        DB::statement('DROP INDEX charges_subscription_period_unique');
        Schema::table('payments', fn (Blueprint $table) => $table->dropColumn(['origin', 'provider', 'provider_environment', 'provider_account_id', 'provider_payment_id', 'provider_status', 'provider_updated_at']));
        Schema::table('charges', fn (Blueprint $table) => $table->dropColumn(['kind', 'provider', 'provider_environment', 'provider_account_id', 'period_start', 'period_end', 'provider_invoice_id', 'provider_invoice_status', 'provider_updated_at']));
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('provider_plan_version_id');
            $table->dropColumn(['billing_mode', 'provider', 'provider_environment', 'provider_account_id', 'provider_subscription_id', 'provider_status', 'external_reference', 'provider_updated_at', 'provider_next_payment_at', 'paid_through', 'trial_ends_at', 'grace_ends_at', 'cancel_requested_at', 'cancelled_at', 'last_synced_at', 'cancel_at_period_end']);
        });
        Schema::dropIfExists('billing_plan_versions');
        $this->restoreSqliteCurrentIndex();
    }

    private function restoreSqliteCurrentIndex(): void
    {
        // SQLite rebuilds tables to add/drop FKs; Laravel loses partial-index predicates.
        if (DB::getDriverName() === 'sqlite') {
            DB::statement('DROP INDEX IF EXISTS subscriptions_one_current');
            DB::statement('CREATE UNIQUE INDEX subscriptions_one_current ON subscriptions (organization_id) WHERE is_current = true');
        }
    }
};
