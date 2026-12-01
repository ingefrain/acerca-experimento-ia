<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('users')->whereNotNull('email')->selectRaw('LOWER(TRIM(email))')->groupByRaw('LOWER(TRIM(email))')->havingRaw('COUNT(*) > 1')->exists()) {
            throw new RuntimeException('Identity migration stopped: ambiguous legacy emails require an authorized resolution; no accounts were modified.');
        }
        Schema::table('users', function (Blueprint $table) {
            $table->string('email')->nullable()->change();
            $pattern = DB::getDriverName() === 'pgsql' ? "username ~ '^[a-z][a-z0-9._-]{2,31}$'" : "username NOT GLOB '*[^a-z0-9._-]*' AND substr(username,1,1) GLOB '[a-z]' AND length(username) BETWEEN 3 AND 32";
            $table->rawColumn('username', "varchar(32) CHECK (username IS NULL OR ($pattern))")->nullable()->unique();
            $table->enum('auth_identity_mode', ['legacy', 'personal'])->default('legacy');
            $table->rawColumn('credential_version', 'integer CHECK (credential_version > 0)')->default(1);
        });
        DB::statement('CREATE UNIQUE INDEX users_email_canonical_unique ON users (LOWER(TRIM(email))) WHERE email IS NOT NULL');
    }

    public function down(): void
    {
        if (DB::table('users')->whereNull('email')->exists()) throw new RuntimeException('Cannot remove alternative identity while accounts without email exist.');
        DB::statement('DROP INDEX users_email_canonical_unique');
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['username']);
            $table->dropColumn(['username', 'auth_identity_mode', 'credential_version']);
            $table->string('email')->nullable(false)->change();
        });
    }
};
