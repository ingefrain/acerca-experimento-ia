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
        DB::statement(strtr('CREATE TABLE employees (id {pk}, organization_id bigint NOT NULL REFERENCES organizations(id) ON DELETE RESTRICT, revision integer NOT NULL DEFAULT 1 CHECK(revision > 0), created_by bigint NOT NULL REFERENCES users(id) ON DELETE RESTRICT, updated_by bigint NOT NULL REFERENCES users(id) ON DELETE RESTRICT, created_at {ts} NOT NULL, updated_at {ts} NOT NULL, identifier_id bigint NOT NULL, display_name varchar(160) NOT NULL CHECK(length(trim(display_name)) BETWEEN 1 AND 160), status varchar(12) NOT NULL CHECK(status IN (\'open\',\'archived\')), archived_at {ts}, CHECK((status=\'open\' AND archived_at IS NULL) OR (status=\'archived\' AND archived_at IS NOT NULL)), FOREIGN KEY(organization_id,identifier_id) REFERENCES employee_access_identifiers(organization_id,id) ON DELETE RESTRICT, UNIQUE(organization_id,id), UNIQUE(organization_id,identifier_id), UNIQUE(organization_id,id,identifier_id))', $types));
        DB::statement(strtr('CREATE INDEX le_person_status ON employees(organization_id,status,id)', $types));
        DB::statement(strtr('CREATE INDEX le_person_name ON employees(organization_id,display_name,id)', $types));
    }

    public function down(): void
    {
        if (Schema::hasTable('employees') && DB::table('employees')->exists()) throw new RuntimeException('Refusing to drop labor evidence.');
        Schema::dropIfExists('employees');
    }
};
