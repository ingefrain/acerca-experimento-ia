<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\{DB,Schema};
return new class extends Migration {
 public function up():void {
  $pg=DB::getDriverName()==='pgsql';$pk=$pg?'bigserial PRIMARY KEY':'INTEGER PRIMARY KEY AUTOINCREMENT';$ts=$pg?'timestamp with time zone':'datetime';
  DB::statement('CREATE UNIQUE INDEX lac_schedule_identity ON labor_attendance_commands(organization_id,employee_id,employment_id,id)');
  DB::statement("CREATE TABLE labor_attendance_schedule_contexts (id $pk,organization_id bigint NOT NULL,employee_id bigint NOT NULL,employment_id bigint NOT NULL,entry_id bigint NOT NULL,operational_date date NOT NULL,origin_entry_id bigint NOT NULL,assignment_id bigint,version_id bigint,policy_version_id bigint,calendar_timezone varchar(64) NOT NULL,resolution varchar(32) NOT NULL,snapshot_json text NOT NULL,snapshot_hash varchar(64) NOT NULL CHECK(length(snapshot_hash)=64),algorithm_version integer NOT NULL CHECK(algorithm_version=1),created_at $ts NOT NULL,UNIQUE(organization_id,entry_id),UNIQUE(organization_id,employee_id,employment_id,entry_id),FOREIGN KEY(organization_id,employee_id,employment_id,entry_id) REFERENCES labor_attendance_commands(organization_id,employee_id,employment_id,id),FOREIGN KEY(organization_id,employee_id,employment_id,origin_entry_id) REFERENCES labor_attendance_schedule_contexts(organization_id,employee_id,employment_id,entry_id),FOREIGN KEY(organization_id,employee_id,employment_id,assignment_id) REFERENCES labor_schedule_assignments(organization_id,employee_id,employment_id,id),FOREIGN KEY(organization_id,version_id) REFERENCES labor_schedule_versions(organization_id,id),FOREIGN KEY(organization_id,policy_version_id) REFERENCES labor_schedule_policy_versions(organization_id,id))");
  DB::statement('CREATE UNIQUE INDEX lasc_daily_origin ON labor_attendance_schedule_contexts(organization_id,employment_id,operational_date) WHERE entry_id=origin_entry_id');
  DB::statement('CREATE INDEX lasc_day ON labor_attendance_schedule_contexts(organization_id,employment_id,operational_date)');
  $condition="NOT EXISTS(SELECT 1 FROM labor_attendance_commands c WHERE c.organization_id=NEW.organization_id AND c.employee_id=NEW.employee_id AND c.employment_id=NEW.employment_id AND c.id=NEW.entry_id AND c.kind='entry' AND c.result='applied') OR (NEW.origin_entry_id<>NEW.entry_id AND NOT EXISTS(SELECT 1 FROM labor_attendance_schedule_contexts o WHERE o.organization_id=NEW.organization_id AND o.employment_id=NEW.employment_id AND o.entry_id=NEW.origin_entry_id AND o.origin_entry_id=o.entry_id AND o.operational_date=NEW.operational_date)) OR (NEW.assignment_id IS NOT NULL AND NOT EXISTS(SELECT 1 FROM labor_schedule_assignments a WHERE a.organization_id=NEW.organization_id AND a.id=NEW.assignment_id AND a.version_id=NEW.version_id))";
  foreach(['INSERT','UPDATE','DELETE'] as $op){$n='lasc_'.strtolower($op);$c=$op==='INSERT'?$condition:'1=1';
   if($pg){$lock=$op==='INSERT'?'PERFORM 1 FROM employments WHERE organization_id=NEW.organization_id AND id=NEW.employment_id FOR UPDATE;':'';DB::unprepared("CREATE OR REPLACE FUNCTION {$n}_guard() RETURNS trigger LANGUAGE plpgsql AS $$ BEGIN $lock IF $c THEN RAISE EXCEPTION 'Schedule context integrity' USING ERRCODE='23514'; END IF; RETURN ".($op==='DELETE'?'OLD':'NEW')."; END $$; CREATE TRIGGER $n BEFORE $op ON labor_attendance_schedule_contexts FOR EACH ROW EXECUTE FUNCTION {$n}_guard()");}
   else DB::unprepared("CREATE TRIGGER $n BEFORE $op ON labor_attendance_schedule_contexts WHEN $c BEGIN SELECT RAISE(ABORT,'Schedule context integrity'); END");
  }
 }
 public function down():void {
  if(DB::table('labor_attendance_schedule_contexts')->exists())throw new RuntimeException('Refusing to remove attendance context history.');
  Schema::dropIfExists('labor_attendance_schedule_contexts');DB::statement('DROP INDEX lac_schedule_identity');
  if(DB::getDriverName()==='pgsql')foreach(['insert','update','delete'] as $op)DB::statement("DROP FUNCTION IF EXISTS lasc_{$op}_guard()");
 }
};
