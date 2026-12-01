<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\{DB,Schema};
return new class extends Migration {
 public function up():void {
  $pg=DB::getDriverName()==='pgsql';$pk=$pg?'bigserial PRIMARY KEY':'INTEGER PRIMARY KEY AUTOINCREMENT';$ts=$pg?'timestamp with time zone':'datetime';
  $org='organization_id bigint NOT NULL REFERENCES organizations(id) ON DELETE RESTRICT';
  DB::statement("CREATE TABLE labor_attendance_commands (id $pk, $org, employee_id bigint NOT NULL, employment_id bigint NOT NULL, employer_entity_id bigint NOT NULL, user_id bigint NOT NULL REFERENCES users(id), link_id bigint NOT NULL, credential_id bigint NOT NULL, command_id varchar(36) NOT NULL, payload_hash varchar(64) NOT NULL, kind varchar(8) NOT NULL CHECK(kind IN ('entry','exit')), result varchar(16) NOT NULL CHECK(result IN ('applied','pending_review')), reason varchar(48) NOT NULL, center_id bigint NOT NULL, point_id bigint NOT NULL, plate_assignment_id bigint NOT NULL, policy_id bigint NOT NULL, center_assignment_id bigint, declared_at $ts, received_at $ts NOT NULL, persisted_at $ts NOT NULL, receipt_json text NOT NULL, UNIQUE(organization_id,employee_id,command_id), UNIQUE(organization_id,id), FOREIGN KEY(organization_id,employer_entity_id,employee_id,employment_id) REFERENCES employments(organization_id,employer_entity_id,employee_id,id), FOREIGN KEY(organization_id,link_id,employee_id,user_id) REFERENCES employee_account_links(organization_id,id,employee_id,user_id), FOREIGN KEY(organization_id,credential_id) REFERENCES labor_browser_credentials(organization_id,id), FOREIGN KEY(organization_id,employer_entity_id,center_id,point_id,plate_assignment_id) REFERENCES labor_plate_assignments(organization_id,employer_entity_id,center_id,point_id,id), FOREIGN KEY(organization_id,employment_id,policy_id) REFERENCES labor_center_policies(organization_id,employment_id,id), FOREIGN KEY(organization_id,employment_id,center_id,center_assignment_id) REFERENCES labor_center_assignments(organization_id,employment_id,center_id,id))");
  DB::statement('CREATE INDEX lac_history ON labor_attendance_commands(organization_id,employee_id,received_at,id)');
  DB::statement("CREATE TABLE labor_attendance_streams ($org, employee_id bigint NOT NULL, employment_id bigint NOT NULL, open_command_id bigint, center_id bigint, local_date date, revision integer NOT NULL DEFAULT 0 CHECK(revision>=0), PRIMARY KEY(organization_id,employment_id), FOREIGN KEY(organization_id,employee_id,employment_id) REFERENCES employments(organization_id,employee_id,id), FOREIGN KEY(organization_id,open_command_id) REFERENCES labor_attendance_commands(organization_id,id), FOREIGN KEY(organization_id,center_id) REFERENCES labor_centers(organization_id,id), CHECK((open_command_id IS NULL AND center_id IS NULL AND local_date IS NULL) OR (open_command_id IS NOT NULL AND center_id IS NOT NULL AND local_date IS NOT NULL)))");
  DB::statement("CREATE TABLE labor_attendance_rejections (id $pk, $org, employee_id bigint, command_id varchar(36), http_status integer NOT NULL CHECK(http_status IN (403,404,409,422,429)), reason varchar(48) NOT NULL, received_at $ts NOT NULL, FOREIGN KEY(organization_id,employee_id) REFERENCES employees(organization_id,id))");
  foreach(['labor_attendance_commands','labor_attendance_rejections','labor_geofence_versions'] as $t){
   if($pg) DB::unprepared("CREATE OR REPLACE FUNCTION {$t}_immutable() RETURNS trigger LANGUAGE plpgsql AS 'BEGIN RAISE EXCEPTION ''Immutable labor evidence''; END'; CREATE TRIGGER {$t}_immutable BEFORE UPDATE OR DELETE ON $t FOR EACH ROW EXECUTE FUNCTION {$t}_immutable()");
   else foreach(['UPDATE','DELETE'] as $op)DB::unprepared("CREATE TRIGGER {$t}_".strtolower($op)." BEFORE $op ON $t BEGIN SELECT RAISE(ABORT,'Immutable labor evidence'); END");
  }
 }
 public function down():void {
  foreach(['labor_attendance_streams','labor_attendance_commands','labor_attendance_rejections'] as $t)if(Schema::hasTable($t)&&DB::table($t)->exists())throw new RuntimeException('Refusing to drop attendance evidence.');
  foreach(['labor_attendance_streams','labor_attendance_commands','labor_attendance_rejections'] as $t)Schema::dropIfExists($t);
  if(DB::getDriverName()==='pgsql') DB::statement('DROP TRIGGER IF EXISTS labor_geofence_versions_immutable ON labor_geofence_versions');
  else foreach(['update','delete'] as $op) DB::statement('DROP TRIGGER IF EXISTS labor_geofence_versions_'.$op);
 }
};
