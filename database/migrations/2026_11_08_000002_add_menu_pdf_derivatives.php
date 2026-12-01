<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('menu_media_versions', function (Blueprint $table) {
            $table->string('pdf_name')->nullable();
            $table->string('pdf_thumbnail_path')->nullable();
            $table->string('conversion_state', 16)->nullable(); // null = legacy PDF.js
            $table->uuid('conversion_token')->nullable();
            $table->string('conversion_directory')->nullable();
            $table->timestamp('conversion_started_at')->nullable();
            $table->json('conversion_manifest')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('menu_media_versions', fn (Blueprint $table) => $table->dropColumn([
            'pdf_name', 'pdf_thumbnail_path', 'conversion_state', 'conversion_token', 'conversion_directory', 'conversion_started_at', 'conversion_manifest',
        ]));
    }
};
