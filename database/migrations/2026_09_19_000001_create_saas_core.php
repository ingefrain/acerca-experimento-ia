<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('is_super_admin')->default(false);
            $table->boolean('is_active')->default(true);
        });
        // Preserve access for the explicitly provisioned internal administrator only.
        DB::table('users')->where('email', 'admin@acerca.mx')->update(['is_super_admin' => true]);
        Schema::table('organization_user', function (Blueprint $table) {
            $table->boolean('is_active')->default(true);
            $table->string('role')->default('organization_viewer')->change();
        });
        DB::table('organization_user')->where('role', 'admin')->update(['role' => 'organization_admin']);
        DB::table('organization_user')->whereNotIn('role', ['organization_admin', 'organization_editor', 'organization_viewer'])->update(['role' => 'organization_viewer']);
        Schema::table('leads', fn (Blueprint $table) => $table->foreignId('organization_id')->nullable()->constrained()->restrictOnDelete());
        Schema::create('plans', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->text('description')->nullable();
            $table->string('billing_interval');
            $table->decimal('price', 12, 2);
            $table->string('currency', 3)->default('MXN');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('plan_id')->constrained()->restrictOnDelete();
            $table->boolean('is_current')->default(true);
            $table->string('status');
            $table->timestampTz('starts_at');
            $table->timestampTz('renews_at')->nullable();
            $table->timestampTz('ends_at')->nullable();
            $table->decimal('amount', 12, 2);
            $table->string('currency', 3)->default('MXN');
            $table->string('billing_interval');
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index(['organization_id', 'status']);
        });
        DB::statement('CREATE UNIQUE INDEX subscriptions_one_current ON subscriptions (organization_id) WHERE is_current = true');
        Schema::create('charges', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('subscription_id')->nullable()->constrained()->restrictOnDelete();
            $table->decimal('amount', 12, 2);
            $table->string('currency', 3)->default('MXN');
            $table->date('due_date');
            $table->string('status')->default('pending');
            $table->string('concept');
            $table->timestamps();
            $table->index(['organization_id', 'status', 'due_date']);
        });
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('subscription_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('charge_id')->constrained()->restrictOnDelete();
            $table->decimal('amount', 12, 2);
            $table->string('currency', 3)->default('MXN');
            $table->timestampTz('paid_at');
            $table->string('payment_method')->nullable();
            $table->string('reference')->nullable();
            $table->string('concept');
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->uuid('idempotency_key')->unique();
            $table->timestamps();
            $table->index(['organization_id', 'paid_at']);
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE charges ADD CONSTRAINT charges_positive CHECK (amount > 0)');
            DB::statement('ALTER TABLE payments ADD CONSTRAINT payments_positive CHECK (amount > 0)');
            DB::statement('ALTER TABLE subscriptions ADD CONSTRAINT subscriptions_amount_valid CHECK (amount >= 0)');
            DB::statement('ALTER TABLE plans ADD CONSTRAINT plans_price_valid CHECK (price >= 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
        Schema::dropIfExists('charges');
        Schema::dropIfExists('subscriptions');
        Schema::dropIfExists('plans');
        Schema::table('leads', fn (Blueprint $table) => $table->dropConstrainedForeignId('organization_id'));
        Schema::table('organization_user', function (Blueprint $table) {
            $table->dropColumn('is_active');
            $table->string('role')->default('admin')->change();
        });
        DB::table('organization_user')->where('role', 'organization_admin')->update(['role' => 'admin']);
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['is_super_admin', 'is_active']));
    }
};
