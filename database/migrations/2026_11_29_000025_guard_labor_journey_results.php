<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\{DB,Schema};
return new class extends Migration {
 public function up():void {
  $pg=DB::getDriverName()==='pgsql';
  $guard=function(string $table,string $op,string $condition,string $name)use($pg){
   $lock=$op==='INSERT'&&in_array($table,['labor_journey_result_inputs','labor_journey_findings'])?'PERFORM 1 FROM labor_journey_result_versions WHERE id=NEW.result_id FOR UPDATE;':'';
   if($pg)DB::unprepared("CREATE OR REPLACE FUNCTION {$name}_fn() RETURNS trigger LANGUAGE plpgsql AS $$ BEGIN $lock IF $condition THEN RAISE EXCEPTION 'Immutable or incomplete journey evidence' USING ERRCODE='23514'; END IF; RETURN ".($op==='DELETE'?'OLD':'NEW')."; END $$; CREATE TRIGGER $name BEFORE $op ON $table FOR EACH ROW EXECUTE FUNCTION {$name}_fn()");
   else DB::unprepared("CREATE TRIGGER $name BEFORE $op ON $table WHEN $condition BEGIN SELECT RAISE(ABORT,'Immutable or incomplete journey evidence'); END");
  };
  foreach(['labor_calculation_policy_versions','labor_journey_result_inputs','labor_journey_findings'] as $i=>$t)foreach(['UPDATE','DELETE'] as $op)$guard($t,$op,'1=1','lj_immutable_'.$i.'_'.strtolower($op));
  foreach(['labor_journey_result_inputs','labor_journey_findings'] as $i=>$t)$guard($t,'INSERT','NOT EXISTS(SELECT 1 FROM labor_journey_result_versions r WHERE r.id=NEW.result_id AND r.organization_id=NEW.organization_id AND r.employee_id=NEW.employee_id AND r.employment_id=NEW.employment_id AND r.sealed_at IS NULL)','lj_child_'.$i);
  $t='labor_journey_result_versions';$guard($t,'DELETE','1=1','lj_result_delete');$guard($t,'INSERT','NEW.sealed_at IS NOT NULL','lj_result_insert');
  $different=[];foreach(Schema::getColumnListing($t) as $c)if($c!=='sealed_at')$different[]=$pg?"NEW.$c IS DISTINCT FROM OLD.$c":"NEW.$c IS NOT OLD.$c";
  $condition='OLD.sealed_at IS NOT NULL OR NEW.sealed_at IS NULL OR '.implode(' OR ',$different)." OR NEW.input_count<>(SELECT count(*) FROM labor_journey_result_inputs i WHERE i.result_id=NEW.id) OR NEW.finding_count<>(SELECT count(*) FROM labor_journey_findings f WHERE f.result_id=NEW.id)";
  $guard($t,'UPDATE',$condition,'lj_result_seal');
 }
 public function down():void {throw new RuntimeException('Journey guards must remain enabled.');}
};
