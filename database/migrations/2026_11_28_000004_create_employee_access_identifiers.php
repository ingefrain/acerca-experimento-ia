<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employee_access_identifiers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $pattern = DB::getDriverName() === 'pgsql' ? "employee_number ~ '^[A-Z0-9][A-Z0-9-]{0,31}$'" : "employee_number NOT GLOB '*[^A-Z0-9-]*' AND substr(employee_number,1,1) GLOB '[A-Z0-9]' AND length(employee_number) BETWEEN 1 AND 32";
            $table->rawColumn('employee_number', "varchar(32) CHECK ($pattern)");
            $table->foreignId('user_id')->nullable()->constrained()->restrictOnDelete();
            $table->rawColumn('status', "varchar(16) CHECK (status IN ('reserved','linked','disabled') AND (status <> 'reserved' OR user_id IS NULL) AND (status <> 'linked' OR user_id IS NOT NULL))");
            $table->rawColumn('revision', 'integer CHECK (revision > 0)')->default(1);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['organization_id', 'employee_number'], 'eai_org_number_unique');
            $table->unique(['organization_id', 'user_id'], 'eai_org_user_unique');
            $table->unique(['organization_id', 'id'], 'eai_org_id_unique');
            $table->index(['user_id', 'status']);
        });
    }
    public function down(): void { Schema::dropIfExists('employee_access_identifiers'); }
};
