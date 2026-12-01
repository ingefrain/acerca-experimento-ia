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
        DB::statement(strtr('CREATE TABLE employer_entities (id {pk}, organization_id bigint NOT NULL REFERENCES organizations(id) ON DELETE RESTRICT, revision integer NOT NULL DEFAULT 1 CHECK(revision > 0), created_by bigint NOT NULL REFERENCES users(id) ON DELETE RESTRICT, updated_by bigint NOT NULL REFERENCES users(id) ON DELETE RESTRICT, created_at {ts} NOT NULL, updated_at {ts} NOT NULL, status varchar(12) NOT NULL CHECK(status IN (\'active\',\'archived\')), archived_at {ts}, CHECK((status=\'active\' AND archived_at IS NULL) OR (status=\'archived\' AND archived_at IS NOT NULL)), UNIQUE(organization_id,id))', $types));
        DB::statement(strtr('CREATE TABLE employer_identity_versions (id {pk}, organization_id bigint NOT NULL REFERENCES organizations(id) ON DELETE RESTRICT, employer_entity_id bigint NOT NULL, version integer NOT NULL CHECK(version > 0), legal_name varchar(200) NOT NULL CHECK(length(trim(legal_name)) BETWEEN 1 AND 200), effective_on date NOT NULL CHECK(length(CAST(effective_on AS varchar))=10), change_kind varchar(16) NOT NULL CHECK(change_kind IN (\'initial\',\'name_change\',\'correction\')), reason_code varchar(32) NOT NULL CHECK(reason_code IN (\'initial_identity\',\'same_employer_rename\',\'data_correction\')), note varchar(240) CHECK(note IS NULL OR length(note)<=240), created_by bigint NOT NULL REFERENCES users(id) ON DELETE RESTRICT, created_at {ts} NOT NULL, FOREIGN KEY(organization_id,employer_entity_id) REFERENCES employer_entities(organization_id,id) ON DELETE RESTRICT, UNIQUE(organization_id,id), UNIQUE(organization_id,employer_entity_id,id), UNIQUE(organization_id,employer_entity_id,version))', $types));
        DB::statement(strtr('CREATE INDEX le_status ON employer_entities(organization_id,status,id)', $types));
        DB::statement(strtr('CREATE INDEX lei_effective ON employer_identity_versions(organization_id,employer_entity_id,effective_on,version)', $types));
    }

    public function down(): void
    {
        if (Schema::hasTable('employer_identity_versions') && DB::table('employer_identity_versions')->exists()) throw new RuntimeException('Refusing to drop labor evidence.');
        if (Schema::hasTable('employer_entities') && DB::table('employer_entities')->exists()) throw new RuntimeException('Refusing to drop labor evidence.');
        Schema::dropIfExists('employer_identity_versions');
        Schema::dropIfExists('employer_entities');
    }
};
