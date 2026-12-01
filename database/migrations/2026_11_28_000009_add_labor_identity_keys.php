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
        DB::statement(strtr('CREATE UNIQUE INDEX l502_identifier_identity ON employee_access_identifiers(organization_id,id,user_id)', $types));
        DB::statement(strtr('CREATE UNIQUE INDEX l502_grant_identity ON employee_access_grants(organization_id,id,user_id)', $types));
    }

    public function down(): void
    {
        if (Schema::hasTable('employee_account_links')) throw new RuntimeException('Remove empty dependent schema before identity keys.');
        DB::statement('DROP INDEX l502_identifier_identity');
        DB::statement('DROP INDEX l502_grant_identity');
    }
};
