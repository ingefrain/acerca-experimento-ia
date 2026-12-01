<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('loyalty_programs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->unique()->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('visits_required');
            $table->timestamps();
            $table->unique(['organization_id', 'id'], 'lp_tenant_id');
        });
        Schema::create('loyalty_milestones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('loyalty_program_id');
            $table->unsignedSmallInteger('position');
            $table->string('description', 500);
            $table->timestamps();
            $table->unique(['organization_id', 'loyalty_program_id', 'position'], 'lm_position');
            $table->unique(['organization_id', 'loyalty_program_id', 'id', 'position'], 'lm_tenant_position');
            $table->foreign(['organization_id', 'loyalty_program_id'], 'lm_program')
                ->references(['organization_id', 'id'])->on('loyalty_programs')->restrictOnDelete();
        });
        Schema::create('loyalty_customers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->string('name');
            $table->string('phone_normalized', 10);
            $table->timestamps();
            $table->unique(['organization_id', 'phone_normalized'], 'lc_tenant_phone');
            $table->unique(['organization_id', 'id'], 'lc_tenant_id');
            $table->index(['organization_id', 'name'], 'lc_tenant_name');
        });
        Schema::create('loyalty_cards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('loyalty_program_id');
            $table->foreignId('loyalty_customer_id');
            $table->unsignedInteger('cycle');
            $table->unsignedSmallInteger('visits_required');
            $table->unsignedSmallInteger('visits_count')->default(0);
            $table->timestampTz('completed_at')->nullable();
            $table->timestamps();
            $table->unique(['organization_id', 'loyalty_customer_id', 'cycle'], 'lcard_customer_cycle');
            $table->unique(['organization_id', 'id'], 'lcard_tenant_id');
            $table->unique(['organization_id', 'loyalty_program_id', 'id'], 'lcard_tenant_program');
            $table->foreign(['organization_id', 'loyalty_program_id'], 'lcard_program')
                ->references(['organization_id', 'id'])->on('loyalty_programs')->restrictOnDelete();
            $table->foreign(['organization_id', 'loyalty_customer_id'], 'lcard_customer')
                ->references(['organization_id', 'id'])->on('loyalty_customers')->restrictOnDelete();
        });
        Schema::create('loyalty_visits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('loyalty_card_id');
            $table->unsignedSmallInteger('position');
            $table->uuid('idempotency_key');
            $table->timestampTz('visited_at');
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['organization_id', 'idempotency_key'], 'lv_operation');
            $table->unique(['organization_id', 'loyalty_card_id', 'position'], 'lv_card_position');
            $table->unique(['organization_id', 'loyalty_card_id', 'id', 'position'], 'lv_tenant_position');
            $table->foreign(['organization_id', 'loyalty_card_id'], 'lv_card')
                ->references(['organization_id', 'id'])->on('loyalty_cards')->restrictOnDelete();
        });
        Schema::create('loyalty_rewards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('loyalty_program_id');
            $table->foreignId('loyalty_card_id');
            $table->foreignId('loyalty_milestone_id');
            $table->foreignId('loyalty_visit_id');
            $table->unsignedSmallInteger('position');
            $table->string('description_snapshot', 500);
            $table->timestampTz('earned_at');
            $table->timestampTz('redeemed_at')->nullable();
            $table->foreignId('redeemed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->uuid('redemption_idempotency_key')->nullable();
            $table->timestamps();
            $table->unique(['organization_id', 'loyalty_card_id', 'position'], 'lr_card_position');
            $table->unique(['organization_id', 'redemption_idempotency_key'], 'lr_redemption_operation');
            $table->foreign(['organization_id', 'loyalty_program_id', 'loyalty_card_id'], 'lr_card')
                ->references(['organization_id', 'loyalty_program_id', 'id'])->on('loyalty_cards')->restrictOnDelete();
            $table->foreign(['organization_id', 'loyalty_program_id', 'loyalty_milestone_id', 'position'], 'lr_milestone')
                ->references(['organization_id', 'loyalty_program_id', 'id', 'position'])->on('loyalty_milestones')->restrictOnDelete();
            $table->foreign(['organization_id', 'loyalty_card_id', 'loyalty_visit_id', 'position'], 'lr_visit')
                ->references(['organization_id', 'loyalty_card_id', 'id', 'position'])->on('loyalty_visits')->restrictOnDelete();
        });

        // PostgreSQL is the deployment target; SQLite enforces the same row checks in tests.
        $checks = [
            'loyalty_programs' => 'visits_required BETWEEN 1 AND 65535',
            'loyalty_milestones' => 'position BETWEEN 1 AND 65535 AND length(trim(description)) > 0',
            'loyalty_customers' => 'length(phone_normalized) = 10 AND length(trim(name)) > 0',
            'loyalty_cards' => 'cycle > 0 AND visits_required BETWEEN 1 AND 65535 AND visits_count BETWEEN 0 AND visits_required',
            'loyalty_visits' => 'position BETWEEN 1 AND 65535',
            'loyalty_rewards' => 'position BETWEEN 1 AND 65535 AND length(trim(description_snapshot)) > 0 AND (redeemed_at IS NULL OR redeemed_at >= earned_at)',
        ];
        $checks['loyalty_customers'] .= DB::getDriverName() === 'sqlite'
            ? " AND phone_normalized NOT GLOB '*[^0-9]*'"
            : " AND phone_normalized ~ '^[0-9]{10}$'";
        foreach ($checks as $table => $condition) {
            if (DB::getDriverName() === 'sqlite') {
                $newCondition = preg_replace('/\\b(visits_required|position|phone_normalized|name|description|cycle|visits_count|description_snapshot|redeemed_at|earned_at)\\b/', 'NEW.$1', $condition);
                foreach (['INSERT', 'UPDATE'] as $event) {
                    DB::statement("CREATE TRIGGER {$table}_check_{$event} BEFORE {$event} ON {$table} WHEN NOT ({$newCondition}) BEGIN SELECT RAISE(ABORT, 'Invalid loyalty record'); END");
                }
            } else {
                DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$table}_valid CHECK ({$condition})");
            }
        }
    }

    public function down(): void
    {
        foreach (['loyalty_rewards', 'loyalty_visits', 'loyalty_cards', 'loyalty_customers', 'loyalty_milestones', 'loyalty_programs'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
