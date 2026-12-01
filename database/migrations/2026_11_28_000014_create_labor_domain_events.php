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
        DB::statement(strtr('CREATE TABLE labor_domain_events (id {pk}, organization_id bigint NOT NULL REFERENCES organizations(id) ON DELETE RESTRICT, actor_user_id bigint NOT NULL REFERENCES users(id) ON DELETE RESTRICT, created_at {ts} NOT NULL, employer_entity_id bigint, employee_id bigint, employment_id bigint, account_link_id bigint, permission_id bigint, subject_revision integer NOT NULL CHECK(subject_revision>0), action varchar(48) NOT NULL CHECK((employer_entity_id IS NOT NULL AND action IN (\'employer_created\',\'employer_identity_added\',\'employer_archived\',\'employer_restored\')) OR (employee_id IS NOT NULL AND action IN (\'employee_created\',\'employee_updated\',\'employee_archived\',\'employee_restored\')) OR (employment_id IS NOT NULL AND action IN (\'employment_started\',\'employment_ended\',\'employment_dates_corrected\',\'employment_cancelled\')) OR (account_link_id IS NOT NULL AND action IN (\'account_link_proposed\',\'account_link_accepted\',\'account_link_rejected\',\'account_link_revoked\')) OR (permission_id IS NOT NULL AND action IN (\'permission_granted\',\'permission_revoked\'))), reason_code varchar(48) NOT NULL CHECK(length(reason_code) BETWEEN 1 AND 48), note varchar(240) CHECK(note IS NULL OR length(note)<=240), command_id varchar(36) NOT NULL CHECK(length(command_id)=36), event_index integer NOT NULL CHECK(event_index>=0), request_digest varchar(64) NOT NULL CHECK(length(request_digest)=64), before_data {json}, after_data {json} NOT NULL, CHECK((CASE WHEN employer_entity_id IS NULL THEN 0 ELSE 1 END+CASE WHEN employee_id IS NULL THEN 0 ELSE 1 END+CASE WHEN employment_id IS NULL THEN 0 ELSE 1 END+CASE WHEN account_link_id IS NULL THEN 0 ELSE 1 END+CASE WHEN permission_id IS NULL THEN 0 ELSE 1 END)=1), FOREIGN KEY(organization_id,employer_entity_id) REFERENCES employer_entities(organization_id,id) ON DELETE RESTRICT, FOREIGN KEY(organization_id,employee_id) REFERENCES employees(organization_id,id) ON DELETE RESTRICT, FOREIGN KEY(organization_id,employment_id) REFERENCES employments(organization_id,id) ON DELETE RESTRICT, FOREIGN KEY(organization_id,account_link_id) REFERENCES employee_account_links(organization_id,id) ON DELETE RESTRICT, FOREIGN KEY(organization_id,permission_id) REFERENCES labor_management_permissions(organization_id,id) ON DELETE RESTRICT, UNIQUE(organization_id,id), UNIQUE(organization_id,command_id,event_index))', $types));
        DB::statement(strtr('CREATE INDEX lde_time ON labor_domain_events(organization_id,created_at,id)', $types));
        DB::statement(strtr('CREATE UNIQUE INDEX lde_employer_entity_id_rev ON labor_domain_events(organization_id,employer_entity_id,subject_revision)', $types));
        DB::statement(strtr('CREATE INDEX lde_employer_entity_id_time ON labor_domain_events(organization_id,employer_entity_id,created_at)', $types));
        DB::statement(strtr('CREATE UNIQUE INDEX lde_employee_id_rev ON labor_domain_events(organization_id,employee_id,subject_revision)', $types));
        DB::statement(strtr('CREATE INDEX lde_employee_id_time ON labor_domain_events(organization_id,employee_id,created_at)', $types));
        DB::statement(strtr('CREATE UNIQUE INDEX lde_employment_id_rev ON labor_domain_events(organization_id,employment_id,subject_revision)', $types));
        DB::statement(strtr('CREATE INDEX lde_employment_id_time ON labor_domain_events(organization_id,employment_id,created_at)', $types));
        DB::statement(strtr('CREATE UNIQUE INDEX lde_account_link_id_rev ON labor_domain_events(organization_id,account_link_id,subject_revision)', $types));
        DB::statement(strtr('CREATE INDEX lde_account_link_id_time ON labor_domain_events(organization_id,account_link_id,created_at)', $types));
        DB::statement(strtr('CREATE UNIQUE INDEX lde_permission_id_rev ON labor_domain_events(organization_id,permission_id,subject_revision)', $types));
        DB::statement(strtr('CREATE INDEX lde_permission_id_time ON labor_domain_events(organization_id,permission_id,created_at)', $types));
    }

    public function down(): void
    {
        if (Schema::hasTable('labor_domain_events') && DB::table('labor_domain_events')->exists()) throw new RuntimeException('Refusing to drop labor evidence.');
        Schema::dropIfExists('labor_domain_events');
    }
};
