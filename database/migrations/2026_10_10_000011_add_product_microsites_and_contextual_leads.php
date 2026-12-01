<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::table('microsites', function (Blueprint $table) {
            $table->string('kind')->default('standard');
            $table->string('creator_name', 160)->nullable();
            $table->string('materials', 255)->nullable();
            $table->string('dimensions', 160)->nullable();
            $table->text('additional_information')->nullable();
            $table->json('photos')->nullable();
            $table->unique(['organization_id', 'id']);
        });
        Schema::table('leads', function (Blueprint $table) {
            $table->string('phone', 30)->nullable()->change();
            $table->unsignedBigInteger('microsite_id')->nullable();
            $table->string('resource_name', 255)->nullable();
            $table->string('submission_key', 64)->nullable();
            $table->foreign(['organization_id', 'microsite_id'])->references(['organization_id', 'id'])->on('microsites')->restrictOnDelete();
            $table->unique(['organization_id', 'submission_key']);
            $table->index(['organization_id', 'microsite_id', 'created_at']);
        });
        if (\Illuminate\Support\Facades\DB::getDriverName() === 'pgsql') {
            \Illuminate\Support\Facades\DB::statement('ALTER TABLE leads ADD CONSTRAINT leads_context_requires_organization CHECK (microsite_id IS NULL OR organization_id IS NOT NULL)');
        } else {
            foreach (['INSERT', 'UPDATE'] as $event) {
                \Illuminate\Support\Facades\DB::statement("CREATE TRIGGER leads_context_".strtolower($event)." BEFORE $event ON leads WHEN NEW.microsite_id IS NOT NULL AND NEW.organization_id IS NULL BEGIN SELECT RAISE(ABORT, 'Organization required for contextual lead'); END");
            }
        }
    }
    public function down(): void {
        if (\Illuminate\Support\Facades\DB::table('leads')->whereNotNull('microsite_id')->exists()
            || \Illuminate\Support\Facades\DB::table('microsites')->where('kind', 'product')->orWhereRaw("photos IS NOT NULL AND CAST(photos AS TEXT) != '[]'")->exists()) {
            throw new RuntimeException('Las fichas y consultas existentes deben conservarse.');
        }
        if (\Illuminate\Support\Facades\DB::getDriverName() === 'pgsql') {
            \Illuminate\Support\Facades\DB::statement('ALTER TABLE leads DROP CONSTRAINT leads_context_requires_organization');
        } else {
            foreach (['insert', 'update'] as $event) \Illuminate\Support\Facades\DB::statement('DROP TRIGGER leads_context_'.$event);
        }
        Schema::table('leads', function (Blueprint $table) {
            $table->dropForeign(['organization_id', 'microsite_id']);
            $table->dropUnique(['organization_id', 'submission_key']);
            $table->dropIndex(['organization_id', 'microsite_id', 'created_at']);
            $table->dropColumn(['microsite_id', 'resource_name', 'submission_key']);
        });
        // Keep nullable phone: historical email-only inquiries must remain valid.
        Schema::table('microsites', function (Blueprint $table) {
            $table->dropUnique(['organization_id', 'id']);
            $table->dropColumn(['kind', 'creator_name', 'materials', 'dimensions', 'additional_information', 'photos']);
        });
    }
};
