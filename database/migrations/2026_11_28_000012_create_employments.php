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
        DB::statement(strtr('CREATE TABLE employments (id {pk}, organization_id bigint NOT NULL REFERENCES organizations(id) ON DELETE RESTRICT, revision integer NOT NULL DEFAULT 1 CHECK(revision > 0), created_by bigint NOT NULL REFERENCES users(id) ON DELETE RESTRICT, updated_by bigint NOT NULL REFERENCES users(id) ON DELETE RESTRICT, created_at {ts} NOT NULL, updated_at {ts} NOT NULL, employee_id bigint NOT NULL, employer_entity_id bigint NOT NULL, hire_identity_version_id bigint NOT NULL, end_identity_version_id bigint, starts_on date NOT NULL CHECK(length(CAST(starts_on AS varchar))=10), ends_on date CHECK(ends_on IS NULL OR length(CAST(ends_on AS varchar))=10), calendar_timezone varchar(64) NOT NULL CHECK(length(calendar_timezone) BETWEEN 1 AND 64), status varchar(12) NOT NULL CHECK(status IN (\'confirmed\',\'cancelled\')), end_reason_code varchar(24) CHECK(end_reason_code IS NULL OR end_reason_code IN (\'period_end\',\'employer_change\',\'other\')), predecessor_id bigint, entry_kind varchar(24) NOT NULL CHECK(entry_kind IN (\'hire\',\'rehire\',\'employer_transfer\')), concurrency_reason varchar(240) CHECK(concurrency_reason IS NULL OR length(concurrency_reason)<=240), cancelled_at {ts}, cancelled_by bigint REFERENCES users(id) ON DELETE RESTRICT, cancellation_reason varchar(24), CHECK(ends_on IS NULL OR ends_on >= starts_on), CHECK((ends_on IS NULL AND end_identity_version_id IS NULL AND end_reason_code IS NULL) OR (ends_on IS NOT NULL AND end_identity_version_id IS NOT NULL AND end_reason_code IS NOT NULL)), CHECK((entry_kind=\'hire\' AND predecessor_id IS NULL) OR (entry_kind<>\'hire\' AND predecessor_id IS NOT NULL AND predecessor_id<>id)), CHECK((status=\'confirmed\' AND cancelled_at IS NULL AND cancelled_by IS NULL AND cancellation_reason IS NULL) OR (status=\'cancelled\' AND cancelled_at IS NOT NULL AND cancelled_by IS NOT NULL AND cancellation_reason IS NOT NULL AND cancellation_reason=\'scheduled_error\')), FOREIGN KEY(organization_id,employee_id) REFERENCES employees(organization_id,id) ON DELETE RESTRICT, FOREIGN KEY(organization_id,employer_entity_id) REFERENCES employer_entities(organization_id,id) ON DELETE RESTRICT, FOREIGN KEY(organization_id,employer_entity_id,hire_identity_version_id) REFERENCES employer_identity_versions(organization_id,employer_entity_id,id) ON DELETE RESTRICT, FOREIGN KEY(organization_id,employer_entity_id,end_identity_version_id) REFERENCES employer_identity_versions(organization_id,employer_entity_id,id) ON DELETE RESTRICT, UNIQUE(organization_id,id), UNIQUE(organization_id,employee_id,id), FOREIGN KEY(organization_id,employee_id,predecessor_id) REFERENCES employments(organization_id,employee_id,id) ON DELETE RESTRICT)', $types));
        DB::statement(strtr('CREATE INDEX lp_employee_dates ON employments(organization_id,employee_id,starts_on,ends_on)', $types));
        DB::statement(strtr('CREATE INDEX lp_employer_dates ON employments(organization_id,employer_entity_id,status,starts_on)', $types));
    }

    public function down(): void
    {
        if (Schema::hasTable('employments') && DB::table('employments')->exists()) throw new RuntimeException('Refusing to drop labor evidence.');
        Schema::dropIfExists('employments');
    }
};
