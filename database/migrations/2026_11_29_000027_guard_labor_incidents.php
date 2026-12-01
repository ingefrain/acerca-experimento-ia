<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
return new class extends Migration {
 public function up():void {
  $pg=DB::getDriverName()==='pgsql';
  $guard=function($table,$op,$condition,$name)use($pg){
   if($pg)DB::unprepared("CREATE OR REPLACE FUNCTION {$name}_fn() RETURNS trigger LANGUAGE plpgsql AS $$ BEGIN IF $condition THEN RAISE EXCEPTION 'Immutable or invalid incident evidence' USING ERRCODE='23514'; END IF; RETURN ".($op==='DELETE'?'OLD':'NEW')."; END $$; CREATE TRIGGER $name BEFORE $op ON $table FOR EACH ROW EXECUTE FUNCTION {$name}_fn()");
   else DB::unprepared("CREATE TRIGGER $name BEFORE $op ON $table WHEN $condition BEGIN SELECT RAISE(ABORT,'Immutable or invalid incident evidence'); END");
  };
  foreach(['labor_incidents','labor_adjustment_proposals','labor_adjustment_decisions','labor_incident_actions','labor_attendance_corrections'] as $i=>$t)foreach(['UPDATE','DELETE'] as $op)$guard($t,$op,'1=1','li_immutable_'.$i.'_'.strtolower($op));
  $guard('labor_attendance_corrections','INSERT',"NOT EXISTS(SELECT 1 FROM labor_adjustment_decisions d WHERE d.id=NEW.decision_id AND d.organization_id=NEW.organization_id AND d.employment_id=NEW.employment_id AND d.decision='admitted')",'li_correction_admitted');
 }
 public function down():void {throw new RuntimeException('Incident guards must remain enabled.');}
};
