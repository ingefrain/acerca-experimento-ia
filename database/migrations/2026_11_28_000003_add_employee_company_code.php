<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            $pattern = DB::getDriverName() === 'pgsql' ? "employee_login_code ~ '^[A-Z][A-Z0-9]{2,11}$'" : "employee_login_code NOT GLOB '*[^A-Z0-9]*' AND substr(employee_login_code,1,1) GLOB '[A-Z]' AND length(employee_login_code) BETWEEN 3 AND 12";
            $table->rawColumn('employee_login_code', "varchar(12) CHECK (employee_login_code IS NULL OR ($pattern))")->nullable()->unique();
        });
    }
    public function down(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            $table->dropUnique(['employee_login_code']);
            $table->dropColumn('employee_login_code');
        });
    }
};
