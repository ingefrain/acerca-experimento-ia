<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\{DB,Schema};
return new class extends Migration {
 public function up():void {
  $pk=DB::getDriverName()==='pgsql'?'bigserial PRIMARY KEY':'INTEGER PRIMARY KEY AUTOINCREMENT';$ts=DB::getDriverName()==='pgsql'?'timestamp with time zone':'datetime';
  $org='organization_id bigint NOT NULL REFERENCES organizations(id) ON DELETE RESTRICT';
  DB::statement("CREATE TABLE labor_binding_policies ($org PRIMARY KEY, mode varchar(16) NOT NULL DEFAULT 'simple' CHECK(mode IN ('automatic','simple','numeric')), request_minutes integer NOT NULL DEFAULT 5 CHECK(request_minutes BETWEEN 1 AND 15), attempts integer NOT NULL DEFAULT 3 CHECK(attempts BETWEEN 1 AND 5), browser_limit integer NOT NULL DEFAULT 2 CHECK(browser_limit BETWEEN 1 AND 10), credential_days integer NOT NULL DEFAULT 90 CHECK(credential_days BETWEEN 1 AND 180), revision integer NOT NULL DEFAULT 1 CHECK(revision>0))");
  DB::statement("CREATE TABLE labor_binding_requests (id $pk, $org, employee_id bigint NOT NULL, user_id bigint NOT NULL REFERENCES users(id), link_id bigint NOT NULL, employment_id bigint NOT NULL, center_id bigint, mode varchar(16) NOT NULL CHECK(mode IN ('automatic','simple','numeric')), nonce_hash varchar(64) NOT NULL, number_hash varchar(64), attempts integer NOT NULL DEFAULT 0 CHECK(attempts>=0), max_attempts integer NOT NULL, browser_label varchar(80) NOT NULL, created_at $ts NOT NULL, expires_at $ts NOT NULL, status varchar(16) NOT NULL CHECK(status IN ('pending','approved','rejected','consumed')), approved_by bigint REFERENCES users(id), authority_id bigint, consumed_at $ts, replace_credential_id bigint, CHECK(expires_at>created_at), UNIQUE(organization_id,id), FOREIGN KEY(organization_id,link_id,employee_id,user_id) REFERENCES employee_account_links(organization_id,id,employee_id,user_id), FOREIGN KEY(organization_id,employee_id,employment_id) REFERENCES employments(organization_id,employee_id,id), FOREIGN KEY(organization_id,authority_id) REFERENCES labor_authorities(organization_id,id))");
  DB::statement('CREATE INDEX lbr_pending ON labor_binding_requests(organization_id,status,expires_at)');
  DB::statement("CREATE TABLE labor_browser_credentials (id $pk, $org, employee_id bigint NOT NULL, user_id bigint NOT NULL REFERENCES users(id), link_id bigint NOT NULL, request_id bigint NOT NULL UNIQUE, secret_hash varchar(64) NOT NULL UNIQUE CHECK(length(secret_hash)=64), issued_at $ts NOT NULL, expires_at $ts NOT NULL, revoked_at $ts, revoked_by bigint REFERENCES users(id), CHECK(expires_at>issued_at), CHECK((revoked_at IS NULL)=(revoked_by IS NULL)), UNIQUE(organization_id,id), FOREIGN KEY(organization_id,link_id,employee_id,user_id) REFERENCES employee_account_links(organization_id,id,employee_id,user_id), FOREIGN KEY(organization_id,request_id) REFERENCES labor_binding_requests(organization_id,id))");
  DB::statement('CREATE INDEX lbc_holder ON labor_browser_credentials(organization_id,user_id,revoked_at,expires_at)');
 }
 public function down():void {
  foreach(['labor_browser_credentials','labor_binding_requests','labor_binding_policies'] as $t)if(Schema::hasTable($t)&&DB::table($t)->exists())throw new RuntimeException('Refusing to drop binding evidence.');
  foreach(['labor_browser_credentials','labor_binding_requests','labor_binding_policies'] as $t)Schema::dropIfExists($t);
 }
};
