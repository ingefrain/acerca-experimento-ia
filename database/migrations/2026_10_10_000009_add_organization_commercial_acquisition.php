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
            $table->foreignId('acquired_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->index('acquired_by');
        });
        DB::statement("ALTER TABLE organizations ADD COLUMN acquisition_type VARCHAR(16) NULL
            CONSTRAINT organizations_acquisition_consistency CHECK (
                (acquisition_type IS NULL AND acquired_by IS NULL)
                OR (acquisition_type IS NOT NULL AND (
                    (acquisition_type = 'directa' AND acquired_by IS NULL)
                    OR (acquisition_type = 'vendedor' AND acquired_by IS NOT NULL)
                ))
            )");
    }

    public function down(): void
    {
        if (DB::table('organizations')->whereNotNull('acquisition_type')->exists()) {
            throw new RuntimeException('Commercial attribution must be preserved; rollback refused.');
        }
        Schema::table('organizations', fn (Blueprint $table) => $table->dropColumn('acquisition_type'));
        Schema::table('organizations', fn (Blueprint $table) => $table->dropIndex(['acquired_by']));
        Schema::table('organizations', fn (Blueprint $table) => $table->dropConstrainedForeignId('acquired_by'));
    }
};
