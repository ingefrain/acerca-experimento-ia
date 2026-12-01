<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('charge_adjustments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('charge_id')->constrained()->restrictOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->string('kind', 16)->default('waiver');
            $table->decimal('amount', 12, 2);
            $table->string('currency', 3);
            $table->text('reason');
            $table->boolean('grants_coverage')->default(false);
            $table->uuid('idempotency_key')->unique();
            $table->timestampTz('created_at')->useCurrent();
            $table->index(['organization_id', 'charge_id', 'created_at'], 'charge_adjustments_audit');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE charge_adjustments ADD CONSTRAINT charge_adjustments_positive CHECK (amount > 0)");
            DB::statement("ALTER TABLE charge_adjustments ADD CONSTRAINT charge_adjustments_kind_valid CHECK (kind = 'waiver')");
            DB::unprepared("CREATE OR REPLACE FUNCTION guard_charge_adjustment_row() RETURNS trigger AS $$
                BEGIN
                    IF TG_OP = 'INSERT' THEN
                        IF NOT EXISTS (SELECT 1 FROM charges WHERE id = NEW.charge_id AND organization_id = NEW.organization_id) THEN
                            RAISE EXCEPTION 'charge_adjustment_organization_mismatch' USING ERRCODE = '23514';
                        END IF;
                        RETURN NEW;
                    END IF;
                    RAISE EXCEPTION 'charge_adjustments_are_immutable' USING ERRCODE = '23514';
                END;
            $$ LANGUAGE plpgsql");
            DB::unprepared('CREATE TRIGGER charge_adjustments_immutable BEFORE INSERT OR UPDATE OR DELETE ON charge_adjustments FOR EACH ROW EXECUTE FUNCTION guard_charge_adjustment_row()');
        } elseif (DB::getDriverName() === 'sqlite') {
            DB::statement("CREATE TRIGGER charge_adjustment_owner BEFORE INSERT ON charge_adjustments WHEN NOT EXISTS (SELECT 1 FROM charges WHERE id = NEW.charge_id AND organization_id = NEW.organization_id) BEGIN SELECT RAISE(ABORT, 'charge_adjustment_organization_mismatch'); END");
            DB::statement("CREATE TRIGGER charge_adjustments_no_update BEFORE UPDATE ON charge_adjustments BEGIN SELECT RAISE(ABORT, 'charge_adjustments_are_immutable'); END");
            DB::statement("CREATE TRIGGER charge_adjustments_no_delete BEFORE DELETE ON charge_adjustments BEGIN SELECT RAISE(ABORT, 'charge_adjustments_are_immutable'); END");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            DB::statement('DROP TRIGGER IF EXISTS charge_adjustment_owner');
            DB::statement('DROP TRIGGER IF EXISTS charge_adjustments_no_update');
            DB::statement('DROP TRIGGER IF EXISTS charge_adjustments_no_delete');
        } elseif (DB::getDriverName() === 'pgsql') {
            DB::statement('DROP TRIGGER IF EXISTS charge_adjustments_immutable ON charge_adjustments');
            DB::statement('DROP FUNCTION IF EXISTS guard_charge_adjustment_row()');
        }
        Schema::dropIfExists('charge_adjustments');
    }
};
