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
            $table->timestampTz('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('void_reason', 500)->nullable();
            $table->dropUnique('lv_card_position');
        });
        Schema::table('loyalty_rewards', function (Blueprint $table) {
            $table->timestampTz('invalidated_at')->nullable();
            $table->dropUnique('lr_card_position');
        });
        // Preserve historical rows; only valid visits/rewards reserve a position.
        DB::statement('CREATE UNIQUE INDEX lv_card_position ON loyalty_visits (organization_id, loyalty_card_id, position) WHERE voided_at IS NULL');
        DB::statement('CREATE UNIQUE INDEX lr_card_position ON loyalty_rewards (organization_id, loyalty_card_id, position) WHERE invalidated_at IS NULL');
        $checks = [
            'loyalty_visits' => '(voided_at IS NULL AND voided_by IS NULL AND void_reason IS NULL) OR (voided_at IS NOT NULL AND voided_at >= visited_at AND void_reason IS NOT NULL AND length(trim(void_reason)) > 0)',
            'loyalty_rewards' => 'invalidated_at IS NULL OR (redeemed_at IS NULL AND invalidated_at >= earned_at)',
        ];
        foreach ($checks as $table => $condition) {
            if (DB::getDriverName() === 'sqlite') {
                $condition = preg_replace('/\b(voided_at|voided_by|void_reason|visited_at|invalidated_at|redeemed_at|earned_at)\b/', 'NEW.$1', $condition);
                foreach (['INSERT', 'UPDATE'] as $event) {
                    DB::statement("CREATE TRIGGER {$table}_void_{$event} BEFORE {$event} ON {$table} WHEN NOT ({$condition}) BEGIN SELECT RAISE(ABORT, 'Invalid loyalty void'); END");
                }
            } else {
                DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$table}_void_valid CHECK ({$condition})");
            }
        }
    }

    public function down(): void
    {
        // Never remove an audit trail as a side effect of rolling back code.
        if (DB::table('loyalty_visits')->whereNotNull('voided_at')->exists()
            || DB::table('loyalty_rewards')->whereNotNull('invalidated_at')->exists()) {
            throw new RuntimeException('Conserva el historial de anulaciones o restaura un respaldo previo antes de retirar esta migración.');
        }
        foreach (['loyalty_visits', 'loyalty_rewards'] as $table) {
            if (DB::getDriverName() === 'sqlite') {
                foreach (['INSERT', 'UPDATE'] as $event) {
                    DB::statement("DROP TRIGGER {$table}_void_{$event}");
                }
            } else {
                DB::statement("ALTER TABLE {$table} DROP CONSTRAINT {$table}_void_valid");
            }
        }
        DB::statement('DROP INDEX lv_card_position');
        DB::statement('DROP INDEX lr_card_position');
        Schema::table('loyalty_visits', function (Blueprint $table) {
            $table->dropForeign(['voided_by']);
            $table->dropColumn(['voided_at', 'voided_by', 'void_reason']);
            $table->unique(['organization_id', 'loyalty_card_id', 'position'], 'lv_card_position');
        });
        Schema::table('loyalty_rewards', function (Blueprint $table) {
            $table->dropColumn('invalidated_at');
            $table->unique(['organization_id', 'loyalty_card_id', 'position'], 'lr_card_position');
        });
    }
};
