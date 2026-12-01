<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
return new class extends Migration {
 public $withinTransaction=false;
 public function up():void {
  if(DB::getDriverName()==='pgsql'){DB::transaction(fn()=>$this->upgrade());return;}
  if(DB::getDriverName()!=='sqlite'||DB::transactionLevel()!==0)throw new RuntimeException('Isolated SQLite migration required.');
  $fk=(int)DB::selectOne('PRAGMA foreign_keys')->foreign_keys;DB::statement('PRAGMA foreign_keys=OFF');
  try{DB::transaction(fn()=>$this->upgrade());}finally{DB::statement('PRAGMA foreign_keys='.($fk?'ON':'OFF'));}
 }
 private function upgrade():void {
  $pg=DB::getDriverName()==='pgsql';$pk=$pg?'bigserial PRIMARY KEY':'INTEGER PRIMARY KEY AUTOINCREMENT';$ts=$pg?'timestamp with time zone':'datetime';$org='organization_id bigint NOT NULL REFERENCES organizations(id)';
  // Existing personal originals retain every byte and their composite identity FK.
  // Terminal evidence must not invent an account link or a personal browser credential.
  if($pg)DB::transaction(function(){foreach(['user_id','link_id','credential_id'] as $c)DB::statement("ALTER TABLE labor_attendance_commands ALTER COLUMN $c DROP NOT NULL");DB::statement("ALTER TABLE labor_attendance_commands ADD COLUMN capture_method varchar(16) NOT NULL DEFAULT 'personal', ADD CONSTRAINT lac_personal_identity CHECK((capture_method IN ('personal','dynamic_qr') AND link_id IS NOT NULL AND credential_id IS NOT NULL AND user_id IS NOT NULL) OR (capture_method='pin' AND link_id IS NULL AND credential_id IS NULL AND user_id IS NULL) OR (capture_method='assisted' AND link_id IS NULL AND credential_id IS NULL AND user_id IS NOT NULL))");});
  else {
   DB::transaction(function(){
    $table='labor_attendance_commands';$sql=DB::table('sqlite_master')->where('type','table')->where('name',$table)->value('sql');
    foreach(['user_id','link_id','credential_id'] as $c){$old="$c bigint NOT NULL";if(substr_count($sql,$old)!==1)throw new RuntimeException('Unexpected original schema');$sql=str_replace($old,"$c bigint",$sql);}
    $sql=str_replace('receipt_json text NOT NULL,',"receipt_json text NOT NULL, capture_method varchar(16) NOT NULL DEFAULT 'personal',",$sql);
    $sql=substr(rtrim($sql),0,-1).", CHECK((capture_method IN ('personal','dynamic_qr') AND link_id IS NOT NULL AND credential_id IS NOT NULL AND user_id IS NOT NULL) OR (capture_method='pin' AND link_id IS NULL AND credential_id IS NULL AND user_id IS NULL) OR (capture_method='assisted' AND link_id IS NULL AND credential_id IS NULL AND user_id IS NOT NULL)))";
    $dependents=DB::table('sqlite_master')->where('type','trigger')->where('tbl_name','<>',$table)->where('sql','like','%labor_attendance_commands%')->get();
    foreach($dependents as $trigger)DB::statement('DROP TRIGGER "'.$trigger->name.'"');
    $saved=DB::table('sqlite_master')->where('tbl_name',$table)->whereIn('type',['index','trigger'])->whereNotNull('sql')->pluck('sql');
    $columns=collect(DB::select('PRAGMA table_info('.$table.')'))->pluck('name')->map(fn($c)=>'"'.$c.'"')->implode(',');
    $sql=preg_replace('/\ACREATE TABLE\s+"?labor_attendance_commands"?/i','CREATE TABLE lac_v23',$sql,1,$count);if($count!==1)throw new RuntimeException('Unexpected table');
    DB::statement($sql);DB::statement("INSERT INTO lac_v23 ($columns) SELECT $columns FROM $table");DB::statement("DROP TABLE $table");DB::statement("ALTER TABLE lac_v23 RENAME TO $table");foreach($saved as $s)DB::unprepared($s);foreach($dependents as $trigger)DB::unprepared($trigger->sql);
    if(DB::select('PRAGMA foreign_key_check'))throw new RuntimeException('Original evidence integrity failed');
   });
  }
  DB::statement('CREATE UNIQUE INDEX lac_subject_original ON labor_attendance_commands(organization_id,employee_id,id)');
  DB::transaction(function()use($pg,$pk,$ts,$org){
   DB::statement("CREATE TABLE labor_terminals (id $pk, $org, employer_entity_id bigint NOT NULL, center_id bigint NOT NULL, point_id bigint NOT NULL, plate_assignment_id bigint NOT NULL, owner_user_id bigint NOT NULL REFERENCES users(id), secret_hash varchar(64) NOT NULL UNIQUE, label varchar(80) NOT NULL, mode varchar(16) NOT NULL CHECK(mode IN ('portable','kiosk')), challenge_seconds integer NOT NULL CHECK(challenge_seconds BETWEEN 15 AND 120), expires_at $ts NOT NULL, revoked_at $ts, created_at $ts NOT NULL, UNIQUE(organization_id,id), FOREIGN KEY(organization_id,employer_entity_id,center_id,point_id,plate_assignment_id) REFERENCES labor_plate_assignments(organization_id,employer_entity_id,center_id,point_id,id))");
   DB::statement("CREATE TABLE labor_terminal_pins ($org, employee_id bigint NOT NULL, secret_hash varchar(255) NOT NULL, revision integer NOT NULL CHECK(revision>0), revoked_at $ts, updated_at $ts NOT NULL, PRIMARY KEY(organization_id,employee_id), FOREIGN KEY(organization_id,employee_id) REFERENCES employees(organization_id,id))");
   DB::statement("CREATE TABLE labor_terminal_challenges (id $pk, $org, terminal_id bigint NOT NULL, secret_hash varchar(64) NOT NULL UNIQUE, expires_at $ts NOT NULL, created_at $ts NOT NULL, UNIQUE(organization_id,id), FOREIGN KEY(organization_id,terminal_id) REFERENCES labor_terminals(organization_id,id))");
   DB::statement("CREATE TABLE labor_terminal_contexts (id $pk, $org, terminal_id bigint NOT NULL, employee_id bigint NOT NULL, employment_id bigint NOT NULL, secret_hash varchar(64) NOT NULL UNIQUE, method varchar(16) NOT NULL CHECK(method IN ('pin','assisted')), pin_revision integer, reason varchar(240), command_uuid varchar(36), expires_at $ts NOT NULL, created_at $ts NOT NULL, UNIQUE(organization_id,id), FOREIGN KEY(organization_id,terminal_id) REFERENCES labor_terminals(organization_id,id), FOREIGN KEY(organization_id,employee_id,employment_id) REFERENCES employments(organization_id,employee_id,id), CHECK((method='pin' AND pin_revision IS NOT NULL AND reason IS NULL) OR (method='assisted' AND pin_revision IS NULL AND length(trim(reason))>=8)))");
   DB::statement("CREATE TABLE labor_terminal_captures (id $pk, $org, command_id bigint NOT NULL, employee_id bigint NOT NULL, terminal_id bigint NOT NULL, context_id bigint, challenge_id bigint, method varchar(16) NOT NULL CHECK(method IN ('pin','assisted','dynamic_qr')), author_user_id bigint REFERENCES users(id), reason varchar(240), kind varchar(16) NOT NULL CHECK(kind IN ('entry','break_start','break_end','exit')), created_at $ts NOT NULL, UNIQUE(organization_id,command_id), UNIQUE(organization_id,context_id), UNIQUE(organization_id,challenge_id,employee_id,kind), FOREIGN KEY(organization_id,employee_id,command_id) REFERENCES labor_attendance_commands(organization_id,employee_id,id), FOREIGN KEY(organization_id,employee_id) REFERENCES employees(organization_id,id), FOREIGN KEY(organization_id,terminal_id) REFERENCES labor_terminals(organization_id,id), FOREIGN KEY(organization_id,context_id) REFERENCES labor_terminal_contexts(organization_id,id), FOREIGN KEY(organization_id,challenge_id) REFERENCES labor_terminal_challenges(organization_id,id), CHECK(method<>'assisted' OR (author_user_id IS NOT NULL AND length(trim(reason))>=8)))");
   // A terminal's location/owner/mode never changes; a place change creates another terminal.
   if($pg)DB::unprepared("CREATE OR REPLACE FUNCTION labor_terminal_identity_guard() RETURNS trigger LANGUAGE plpgsql AS 'BEGIN IF TG_OP=''DELETE'' THEN RAISE EXCEPTION ''Immutable terminal identity''; END IF; IF (to_jsonb(NEW)-''revoked_at'') IS DISTINCT FROM (to_jsonb(OLD)-''revoked_at'') OR (OLD.revoked_at IS NOT NULL AND NEW.revoked_at IS DISTINCT FROM OLD.revoked_at) THEN RAISE EXCEPTION ''Immutable terminal identity''; END IF; RETURN NEW; END'; CREATE TRIGGER labor_terminal_identity_guard BEFORE UPDATE OR DELETE ON labor_terminals FOR EACH ROW EXECUTE FUNCTION labor_terminal_identity_guard()");
   else {
    $checks=[];foreach(\Illuminate\Support\Facades\Schema::getColumnListing('labor_terminals') as $column)if($column!=='revoked_at')$checks[]="NEW.$column IS NOT OLD.$column";$checks[]='(OLD.revoked_at IS NOT NULL AND NEW.revoked_at IS NOT OLD.revoked_at)';
    DB::unprepared("CREATE TRIGGER labor_terminal_identity_update BEFORE UPDATE ON labor_terminals WHEN ".implode(' OR ',$checks)." BEGIN SELECT RAISE(ABORT,'Immutable terminal identity'); END");DB::unprepared("CREATE TRIGGER labor_terminal_identity_delete BEFORE DELETE ON labor_terminals BEGIN SELECT RAISE(ABORT,'Immutable terminal identity'); END");
   }
   foreach(['labor_terminal_challenges','labor_terminal_captures'] as $t){
    if($pg)DB::unprepared("CREATE OR REPLACE FUNCTION {$t}_immutable() RETURNS trigger LANGUAGE plpgsql AS 'BEGIN RAISE EXCEPTION ''Immutable terminal evidence''; END'; CREATE TRIGGER {$t}_immutable BEFORE UPDATE OR DELETE ON $t FOR EACH ROW EXECUTE FUNCTION {$t}_immutable()");
    else foreach(['UPDATE','DELETE'] as $op)DB::unprepared("CREATE TRIGGER {$t}_".strtolower($op)." BEFORE $op ON $t BEGIN SELECT RAISE(ABORT,'Immutable terminal evidence'); END");
   }
  });
 }
 public function down():void {throw new RuntimeException('Terminal evidence requires forward recovery.');}
};
