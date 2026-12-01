<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
return new class extends Migration {
 public function up():void {
  $pg=DB::getDriverName()==='pgsql';foreach(['labor_offline_authorizations','labor_offline_revocations','labor_offline_declarations','labor_offline_conflicts','labor_capture_batches','labor_capture_batch_results','labor_offline_proposal_sources'] as $i=>$t)foreach(['UPDATE','DELETE'] as $op){$n='lo_immutable_'.$i.'_'.strtolower($op);if($pg)DB::unprepared("CREATE OR REPLACE FUNCTION {$n}_fn() RETURNS trigger LANGUAGE plpgsql AS $$ BEGIN RAISE EXCEPTION 'Immutable offline evidence' USING ERRCODE='23514'; END $$; CREATE TRIGGER $n BEFORE $op ON $t FOR EACH ROW EXECUTE FUNCTION {$n}_fn()");else DB::unprepared("CREATE TRIGGER $n BEFORE $op ON $t BEGIN SELECT RAISE(ABORT,'Immutable offline evidence'); END");}
 }
 public function down():void {throw new RuntimeException('Offline guards must remain enabled.');}
};
