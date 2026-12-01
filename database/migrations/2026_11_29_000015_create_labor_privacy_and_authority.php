<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
  $pk=DB::getDriverName()==='pgsql'?'bigserial PRIMARY KEY':'INTEGER PRIMARY KEY AUTOINCREMENT';
  $ts=DB::getDriverName()==='pgsql'?'timestamp with time zone':'datetime';
  $org='organization_id bigint NOT NULL REFERENCES organizations(id) ON DELETE RESTRICT';
  DB::statement("CREATE TABLE labor_onboarding_operators (id $pk, $org, user_id bigint NOT NULL REFERENCES users(id), expires_at $ts NOT NULL, revoked_at $ts, UNIQUE(organization_id,user_id))");
  DB::statement("CREATE TABLE labor_authorities (id $pk, $org, user_id bigint NOT NULL REFERENCES users(id), capability varchar(48) NOT NULL, employer_entity_id bigint, center_id bigint, employee_id bigint, parent_id bigint, granted_by bigint NOT NULL REFERENCES users(id), verified_reference varchar(160) NOT NULL, created_at $ts NOT NULL, expires_at $ts NOT NULL, revoked_at $ts, revoked_by bigint REFERENCES users(id), CHECK(user_id<>granted_by), CHECK(expires_at>created_at), CHECK((revoked_at IS NULL)=(revoked_by IS NULL)), UNIQUE(organization_id,id), FOREIGN KEY(organization_id,parent_id) REFERENCES labor_authorities(organization_id,id), FOREIGN KEY(organization_id,employer_entity_id) REFERENCES employer_entities(organization_id,id), FOREIGN KEY(organization_id,employee_id) REFERENCES employees(organization_id,id))");
  DB::statement('CREATE INDEX la_actor_cap ON labor_authorities(organization_id,user_id,capability,revoked_at)');
  DB::statement("CREATE TABLE labor_control_events (id $pk, $org, actor_user_id bigint NOT NULL REFERENCES users(id), action varchar(64) NOT NULL, subject_id bigint NOT NULL, detail text NOT NULL, created_at $ts NOT NULL)");
  DB::statement("CREATE TABLE labor_privacy_drafts (id $pk, $org, employer_entity_id bigint NOT NULL, revision integer NOT NULL CHECK(revision>0), title varchar(160) NOT NULL, content_html text NOT NULL, source_text text NOT NULL, effective_at $ts NOT NULL, updated_by bigint NOT NULL REFERENCES users(id), updated_at $ts NOT NULL, UNIQUE(organization_id,employer_entity_id), FOREIGN KEY(organization_id,employer_entity_id) REFERENCES employer_entities(organization_id,id))");
  DB::statement("CREATE TABLE labor_privacy_versions (id $pk, $org, employer_entity_id bigint NOT NULL, version integer NOT NULL CHECK(version>0), title varchar(160) NOT NULL, content_html text NOT NULL, source_text text NOT NULL, content_hash varchar(64) NOT NULL CHECK(length(content_hash)=64), published_at $ts NOT NULL, effective_at $ts NOT NULL, published_by bigint NOT NULL REFERENCES users(id), UNIQUE(organization_id,id), UNIQUE(organization_id,employer_entity_id,version), FOREIGN KEY(organization_id,employer_entity_id) REFERENCES employer_entities(organization_id,id))");
  // Composite reference proves the exact association rather than merely the current account.
  DB::statement('CREATE UNIQUE INDEX llink_receipt_identity ON employee_account_links(organization_id,id,employee_id,user_id)');
  DB::statement("CREATE TABLE labor_privacy_receipts (id $pk, $org, employee_id bigint NOT NULL, user_id bigint NOT NULL, link_id bigint NOT NULL, notice_id bigint NOT NULL, content_hash varchar(64) NOT NULL, received_at $ts NOT NULL, UNIQUE(organization_id,employee_id,user_id,link_id,notice_id), FOREIGN KEY(organization_id,link_id,employee_id,user_id) REFERENCES employee_account_links(organization_id,id,employee_id,user_id), FOREIGN KEY(organization_id,notice_id) REFERENCES labor_privacy_versions(organization_id,id))");
  foreach(['labor_control_events','labor_privacy_versions','labor_privacy_receipts'] as $table) {
   if(DB::getDriverName()==='pgsql') {
    DB::unprepared("CREATE OR REPLACE FUNCTION {$table}_immutable() RETURNS trigger LANGUAGE plpgsql AS 'BEGIN RAISE EXCEPTION ''Immutable labor evidence''; END'; CREATE TRIGGER {$table}_immutable BEFORE UPDATE OR DELETE ON $table FOR EACH ROW EXECUTE FUNCTION {$table}_immutable()");
   } else foreach(['UPDATE','DELETE'] as $op) DB::unprepared("CREATE TRIGGER {$table}_".strtolower($op)." BEFORE $op ON $table BEGIN SELECT RAISE(ABORT,'Immutable labor evidence'); END");
  }
 }
 public function down(): void {
  foreach(['labor_privacy_receipts','labor_privacy_versions','labor_privacy_drafts','labor_control_events','labor_authorities','labor_onboarding_operators'] as $t)
   if(Schema::hasTable($t)&&DB::table($t)->exists()) throw new RuntimeException('Refusing to drop labor evidence.');
  foreach(['labor_privacy_receipts','labor_privacy_versions','labor_privacy_drafts','labor_control_events','labor_authorities','labor_onboarding_operators'] as $t) Schema::dropIfExists($t);
  DB::statement('DROP INDEX IF EXISTS llink_receipt_identity');
 }
};
