<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscription_state_changes', fn (Blueprint $t) => $t->json('metadata')->nullable());
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared("CREATE OR REPLACE FUNCTION guard_subscription_history() RETURNS trigger AS $$ BEGIN IF TG_OP='INSERT' THEN IF NOT EXISTS(SELECT 1 FROM subscriptions WHERE id=NEW.subscription_id AND organization_id=NEW.organization_id) THEN RAISE EXCEPTION 'subscription_history_tenant_mismatch' USING ERRCODE='23514'; END IF; RETURN NEW; END IF; RAISE EXCEPTION 'subscription_history_immutable' USING ERRCODE='23514'; END; $$ LANGUAGE plpgsql");
            DB::unprepared('CREATE TRIGGER subscription_history_guard BEFORE INSERT OR UPDATE OR DELETE ON subscription_state_changes FOR EACH ROW EXECUTE FUNCTION guard_subscription_history()');
        } elseif (DB::getDriverName() === 'sqlite') {
            DB::statement("CREATE TRIGGER subscription_history_owner BEFORE INSERT ON subscription_state_changes WHEN NOT EXISTS(SELECT 1 FROM subscriptions WHERE id=NEW.subscription_id AND organization_id=NEW.organization_id) BEGIN SELECT RAISE(ABORT,'subscription_history_tenant_mismatch'); END");
            foreach (['UPDATE', 'DELETE'] as $op) {
                DB::statement('CREATE TRIGGER subscription_history_no_'.strtolower($op)." BEFORE $op ON subscription_state_changes BEGIN SELECT RAISE(ABORT,'subscription_history_immutable'); END");
            }
        }
    }

    public function down(): void
    {
        if (DB::table('subscription_state_changes')->whereNotNull('metadata')->exists()) {
            throw new RuntimeException('Preserve structured subscription history before rollback.');
        }
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('DROP TRIGGER subscription_history_guard ON subscription_state_changes');
            DB::statement('DROP FUNCTION guard_subscription_history()');
        } elseif (DB::getDriverName() === 'sqlite') {
            foreach (['owner', 'no_update', 'no_delete'] as $name) {
                DB::statement('DROP TRIGGER IF EXISTS subscription_history_'.$name);
            }
        }
        Schema::table('subscription_state_changes', fn (Blueprint $t) => $t->dropColumn('metadata'));
    }
};
