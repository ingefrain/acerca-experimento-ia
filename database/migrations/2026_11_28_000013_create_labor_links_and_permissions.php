<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// P502: additive schema. Execution requires an explicitly authorized isolated laboratory.
return new class extends Migration
{
    public function up(): void
    {
        $pg = DB::getDriverName() === 'pgsql';
        $types = ['{pk}' => $pg ? 'bigserial PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT',
            '{ts}' => $pg ? 'timestamp(0) with time zone' : 'datetime', '{json}' => $pg ? 'jsonb' : 'text'];
        DB::statement(strtr('CREATE TABLE employee_account_links (id {pk}, organization_id bigint NOT NULL REFERENCES organizations(id) ON DELETE RESTRICT, revision integer NOT NULL DEFAULT 1 CHECK(revision > 0), created_by bigint NOT NULL REFERENCES users(id) ON DELETE RESTRICT, updated_by bigint NOT NULL REFERENCES users(id) ON DELETE RESTRICT, created_at {ts} NOT NULL, updated_at {ts} NOT NULL, employee_id bigint NOT NULL, identifier_id bigint NOT NULL, user_id bigint NOT NULL REFERENCES users(id) ON DELETE RESTRICT, grant_id bigint NOT NULL, status varchar(12) NOT NULL CHECK(status IN (\'pending\',\'accepted\',\'rejected\',\'revoked\')), verified_by bigint NOT NULL REFERENCES users(id) ON DELETE RESTRICT, verified_at {ts} NOT NULL, verification_method varchar(32) NOT NULL CHECK(verification_method IN (\'in_person\',\'existing_labor_record\')), proposed_at {ts} NOT NULL, expires_at {ts} NOT NULL, accepted_at {ts}, accepted_grant_revision integer CHECK(accepted_grant_revision IS NULL OR accepted_grant_revision>0), closed_at {ts}, closed_by bigint REFERENCES users(id) ON DELETE RESTRICT, close_reason varchar(24) CHECK(close_reason IS NULL OR close_reason IN (\'holder_rejected\',\'manager_revoked\',\'holder_revoked\',\'proposal_expired\',\'identity_conflict\')), CHECK(verified_by=created_by AND verified_by<>user_id), CHECK(expires_at>proposed_at), CHECK((accepted_at IS NULL AND accepted_grant_revision IS NULL) OR (accepted_at IS NOT NULL AND accepted_grant_revision IS NOT NULL AND accepted_at>=proposed_at AND accepted_at<expires_at)), CHECK((status IN (\'pending\',\'rejected\') AND accepted_at IS NULL) OR (status=\'accepted\' AND accepted_at IS NOT NULL) OR status=\'revoked\'), CHECK((status IN (\'pending\',\'accepted\') AND closed_at IS NULL AND closed_by IS NULL AND close_reason IS NULL) OR (status IN (\'rejected\',\'revoked\') AND closed_at IS NOT NULL AND closed_by IS NOT NULL AND close_reason IS NOT NULL)), FOREIGN KEY(organization_id,employee_id,identifier_id) REFERENCES employees(organization_id,id,identifier_id) ON DELETE RESTRICT, FOREIGN KEY(organization_id,identifier_id,user_id) REFERENCES employee_access_identifiers(organization_id,id,user_id) ON DELETE RESTRICT, FOREIGN KEY(organization_id,grant_id,user_id) REFERENCES employee_access_grants(organization_id,id,user_id) ON DELETE RESTRICT, UNIQUE(organization_id,id))', $types));
        DB::statement(strtr('CREATE UNIQUE INDEX llink_employee_live ON employee_account_links(organization_id,employee_id) WHERE status IN (\'pending\',\'accepted\')', $types));
        DB::statement(strtr('CREATE UNIQUE INDEX llink_user_live ON employee_account_links(organization_id,user_id) WHERE status IN (\'pending\',\'accepted\')', $types));
        DB::statement(strtr('CREATE INDEX llink_history ON employee_account_links(organization_id,employee_id,created_at)', $types));
        DB::statement(strtr('CREATE TABLE labor_management_permissions (id {pk}, organization_id bigint NOT NULL REFERENCES organizations(id) ON DELETE RESTRICT, revision integer NOT NULL DEFAULT 1 CHECK(revision > 0), created_by bigint NOT NULL REFERENCES users(id) ON DELETE RESTRICT, updated_by bigint NOT NULL REFERENCES users(id) ON DELETE RESTRICT, created_at {ts} NOT NULL, updated_at {ts} NOT NULL, manager_user_id bigint NOT NULL, capability varchar(48) NOT NULL CHECK(capability IN (\'employee.view\',\'employee.create\',\'employee.edit\',\'employer.view\',\'employer.manage\',\'employment.create\',\'employment.edit\',\'employment.end\',\'employment.rehire\',\'history.view\',\'account.link\')), scope_type varchar(16) NOT NULL CHECK(scope_type=\'organization\'), manager_authorized_at {ts} NOT NULL, granted_by bigint NOT NULL REFERENCES users(id) ON DELETE RESTRICT, granted_at {ts} NOT NULL, revoked_by bigint REFERENCES users(id) ON DELETE RESTRICT, revoked_at {ts}, CHECK(granted_by<>manager_user_id), CHECK((revoked_at IS NULL AND revoked_by IS NULL) OR (revoked_at IS NOT NULL AND revoked_by IS NOT NULL AND revoked_at>=granted_at)), FOREIGN KEY(organization_id,manager_user_id) REFERENCES employee_access_managers(organization_id,user_id) ON DELETE RESTRICT, UNIQUE(organization_id,id))', $types));
        DB::statement(strtr('CREATE UNIQUE INDEX lperm_live ON labor_management_permissions(organization_id,manager_user_id,capability) WHERE revoked_at IS NULL', $types));
        DB::statement(strtr('CREATE INDEX lperm_manager ON labor_management_permissions(organization_id,manager_user_id,revoked_at)', $types));
    }

    public function down(): void
    {
        if (Schema::hasTable('labor_management_permissions') && DB::table('labor_management_permissions')->exists()) throw new RuntimeException('Refusing to drop labor evidence.');
        if (Schema::hasTable('employee_account_links') && DB::table('employee_account_links')->exists()) throw new RuntimeException('Refusing to drop labor evidence.');
        Schema::dropIfExists('labor_management_permissions');
        Schema::dropIfExists('employee_account_links');
    }
};
