<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('menu_pdf_admission', function (Blueprint $table) {
            $table->unsignedInteger('id')->primary();
        });
        DB::table('menu_pdf_admission')->insert(['id' => 1]);
        Schema::create('menu_pdf_jobs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('menu_id')->constrained()->restrictOnDelete();
            $table->foreignId('version_id')->constrained('menu_media_versions')->restrictOnDelete();
            $table->foreignId('source_version_id')->constrained('menu_media_versions')->restrictOnDelete();
            $table->unsignedBigInteger('expected_published_id')->nullable();
            $table->uuid('upload_token');
            $table->string('policy', 16);
            $table->string('state', 16)->index();
            $table->string('directory');
            $table->unsignedBigInteger('reserved_bytes');
            $table->unsignedInteger('attempts')->default(0);
            $table->unsignedInteger('total_pages')->default(0);
            $table->unsignedInteger('completed_pages')->default(0);
            $table->unsignedInteger('current_page')->default(0);
            $table->timestamp('started_at')->nullable();
            $table->timestamp('heartbeat_at')->nullable();
            $table->timestamp('available_at')->nullable()->index();
            $table->timestamp('expires_at')->index();
            $table->timestamp('finished_at')->nullable();
            $table->timestamp('source_deleted_at')->nullable();
            $table->string('error_code', 40)->nullable();
            $table->timestamps();
            $table->unique(['menu_id', 'upload_token']);
            $table->index(['menu_id', 'state']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('menu_pdf_jobs');
        Schema::dropIfExists('menu_pdf_admission');
    }
};
