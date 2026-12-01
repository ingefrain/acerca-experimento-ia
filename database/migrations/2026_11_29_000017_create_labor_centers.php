<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\{DB,Schema};
return new class extends Migration {
 public function up():void {
  $pk=DB::getDriverName()==='pgsql'?'bigserial PRIMARY KEY':'INTEGER PRIMARY KEY AUTOINCREMENT';$ts=DB::getDriverName()==='pgsql'?'timestamp with time zone':'datetime';
  $org='organization_id bigint NOT NULL REFERENCES organizations(id) ON DELETE RESTRICT';
  DB::statement('CREATE UNIQUE INDEX employment_center_identity ON employments(organization_id,employer_entity_id,employee_id,id)');
  DB::statement("CREATE TABLE labor_centers (id $pk, $org, employer_entity_id bigint NOT NULL, kind varchar(16) NOT NULL CHECK(kind IN ('permanent','work')), name varchar(160) NOT NULL, status varchar(12) NOT NULL DEFAULT 'active' CHECK(status IN ('active','closed')), revision integer NOT NULL DEFAULT 1 CHECK(revision>0), created_at $ts NOT NULL, closed_at $ts, UNIQUE(organization_id,id), UNIQUE(organization_id,employer_entity_id,id), FOREIGN KEY(organization_id,employer_entity_id) REFERENCES employer_entities(organization_id,id))");
  DB::statement("CREATE TABLE labor_points (id $pk, $org, employer_entity_id bigint NOT NULL, center_id bigint NOT NULL, name varchar(160) NOT NULL, status varchar(12) NOT NULL DEFAULT 'active' CHECK(status IN ('active','closed')), created_at $ts NOT NULL, UNIQUE(organization_id,id), UNIQUE(organization_id,employer_entity_id,center_id,id), FOREIGN KEY(organization_id,employer_entity_id,center_id) REFERENCES labor_centers(organization_id,employer_entity_id,id))");
  DB::statement("CREATE TABLE labor_plates (id $pk, $org, public_id varchar(48) NOT NULL UNIQUE, created_at $ts NOT NULL, UNIQUE(organization_id,id))");
  DB::statement("CREATE TABLE labor_plate_assignments (id $pk, $org, employer_entity_id bigint NOT NULL, center_id bigint NOT NULL, point_id bigint NOT NULL, plate_id bigint NOT NULL, starts_at $ts NOT NULL, closed_at $ts, CHECK(closed_at IS NULL OR closed_at>=starts_at), UNIQUE(organization_id,id), UNIQUE(organization_id,employer_entity_id,center_id,point_id,id), FOREIGN KEY(organization_id,employer_entity_id,center_id,point_id) REFERENCES labor_points(organization_id,employer_entity_id,center_id,id), FOREIGN KEY(organization_id,plate_id) REFERENCES labor_plates(organization_id,id))");
  DB::statement('CREATE UNIQUE INDEX lpa_current ON labor_plate_assignments(organization_id,plate_id) WHERE closed_at IS NULL');
  DB::statement("CREATE TABLE labor_center_policies (id $pk, $org, employer_entity_id bigint NOT NULL, employee_id bigint NOT NULL, employment_id bigint NOT NULL, mode varchar(16) NOT NULL CHECK(mode IN ('specific','any_active')), created_at $ts NOT NULL, closed_at $ts, UNIQUE(organization_id,id), UNIQUE(organization_id,employment_id,id), FOREIGN KEY(organization_id,employer_entity_id,employee_id,employment_id) REFERENCES employments(organization_id,employer_entity_id,employee_id,id))");
  DB::statement('CREATE UNIQUE INDEX lcp_current ON labor_center_policies(organization_id,employment_id) WHERE closed_at IS NULL');
  DB::statement("CREATE TABLE labor_center_assignments (id $pk, $org, employer_entity_id bigint NOT NULL, employee_id bigint NOT NULL, employment_id bigint NOT NULL, center_id bigint NOT NULL, starts_on date NOT NULL, ends_on date, revoked_at $ts, created_at $ts NOT NULL, CHECK(ends_on IS NULL OR ends_on>=starts_on), UNIQUE(organization_id,id), UNIQUE(organization_id,employment_id,center_id,id), FOREIGN KEY(organization_id,employer_entity_id,employee_id,employment_id) REFERENCES employments(organization_id,employer_entity_id,employee_id,id), FOREIGN KEY(organization_id,employer_entity_id,center_id) REFERENCES labor_centers(organization_id,employer_entity_id,id))");
  DB::statement('CREATE INDEX lca_period ON labor_center_assignments(organization_id,employment_id,center_id,starts_on,ends_on)');
  DB::statement("CREATE TABLE labor_geofence_versions (id $pk, $org, center_id bigint NOT NULL, version integer NOT NULL CHECK(version>0), definition_json text NOT NULL, created_at $ts NOT NULL, UNIQUE(organization_id,center_id,version), FOREIGN KEY(organization_id,center_id) REFERENCES labor_centers(organization_id,id))");
  // Historical identities cannot be rewritten. The only permitted transition closes/revokes once.
  foreach(['labor_plate_assignments'=>'closed_at','labor_center_policies'=>'closed_at','labor_center_assignments'=>'revoked_at'] as $table=>$field) {
   if(DB::getDriverName()==='pgsql'){
    DB::unprepared("CREATE OR REPLACE FUNCTION {$table}_history() RETURNS trigger LANGUAGE plpgsql AS 'BEGIN IF TG_OP=''DELETE'' THEN RAISE EXCEPTION ''Immutable history''; END IF; IF (to_jsonb(NEW)-''$field'') IS DISTINCT FROM (to_jsonb(OLD)-''$field'') OR (OLD.$field IS NOT NULL AND NEW.$field IS DISTINCT FROM OLD.$field) THEN RAISE EXCEPTION ''Immutable history''; END IF; RETURN NEW; END'; CREATE TRIGGER {$table}_history BEFORE UPDATE OR DELETE ON $table FOR EACH ROW EXECUTE FUNCTION {$table}_history()");
   }else{
    $checks=[];foreach(Schema::getColumnListing($table) as $column)if($column!==$field)$checks[]="NEW.$column IS NOT OLD.$column";
    $checks[]="(OLD.$field IS NOT NULL AND NEW.$field IS NOT OLD.$field)";
    DB::unprepared("CREATE TRIGGER {$table}_history_update BEFORE UPDATE ON $table WHEN ".implode(' OR ',$checks)." BEGIN SELECT RAISE(ABORT,'Immutable history'); END");
    DB::unprepared("CREATE TRIGGER {$table}_history_delete BEFORE DELETE ON $table BEGIN SELECT RAISE(ABORT,'Immutable history'); END");
   }
  }
  if(DB::getDriverName()==='pgsql') {
   DB::statement('ALTER TABLE labor_authorities ADD CONSTRAINT la_center_tenant FOREIGN KEY(organization_id,employer_entity_id,center_id) REFERENCES labor_centers(organization_id,employer_entity_id,id)');
   DB::statement('ALTER TABLE labor_binding_requests ADD CONSTRAINT lbr_center_tenant FOREIGN KEY(organization_id,center_id) REFERENCES labor_centers(organization_id,id)');
  } else {
   foreach(['INSERT','UPDATE'] as $op) {
    DB::unprepared("CREATE TRIGGER la_center_".strtolower($op)." BEFORE $op ON labor_authorities WHEN NEW.center_id IS NOT NULL AND NOT EXISTS(SELECT 1 FROM labor_centers WHERE organization_id=NEW.organization_id AND id=NEW.center_id AND employer_entity_id=NEW.employer_entity_id) BEGIN SELECT RAISE(ABORT,'Center tenant mismatch'); END");
    DB::unprepared("CREATE TRIGGER lbr_center_".strtolower($op)." BEFORE $op ON labor_binding_requests WHEN NEW.center_id IS NOT NULL AND NOT EXISTS(SELECT 1 FROM labor_centers WHERE organization_id=NEW.organization_id AND id=NEW.center_id) BEGIN SELECT RAISE(ABORT,'Center tenant mismatch'); END");
   }
  }
 }
 public function down():void {
  foreach(['labor_geofence_versions','labor_center_assignments','labor_center_policies','labor_plate_assignments','labor_plates','labor_points','labor_centers'] as $t)if(Schema::hasTable($t)&&DB::table($t)->exists())throw new RuntimeException('Refusing to drop location evidence.');
  if(DB::getDriverName()==='pgsql'){
   DB::statement('ALTER TABLE labor_authorities DROP CONSTRAINT IF EXISTS la_center_tenant');
   DB::statement('ALTER TABLE labor_binding_requests DROP CONSTRAINT IF EXISTS lbr_center_tenant');
  }else foreach(['insert','update'] as $op){DB::statement('DROP TRIGGER IF EXISTS la_center_'.$op);DB::statement('DROP TRIGGER IF EXISTS lbr_center_'.$op);}
  foreach(['labor_geofence_versions','labor_center_assignments','labor_center_policies','labor_plate_assignments','labor_plates','labor_points','labor_centers'] as $t)Schema::dropIfExists($t);
  DB::statement('DROP INDEX IF EXISTS employment_center_identity');
 }
};
