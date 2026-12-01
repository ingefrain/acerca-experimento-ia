<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('menu_media_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('menu_id')->constrained()->cascadeOnDelete();
            $table->string('mode', 16);
            $table->string('status', 16)->default('draft');
            $table->string('pdf_path')->nullable();
            $table->uuid('pdf_upload_token')->nullable();
            $table->unsignedBigInteger('pdf_size')->nullable();
            $table->char('pdf_sha256', 64)->nullable();
            $table->unsignedSmallInteger('pdf_pages')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
            $table->index(['menu_id', 'status', 'updated_at']);
        });

        Schema::create('menu_media_pages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('menu_media_version_id')->constrained()->cascadeOnDelete();
            $table->uuid('upload_token');
            $table->string('image_path');
            $table->unsignedInteger('width');
            $table->unsignedInteger('height');
            $table->unsignedBigInteger('file_size');
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
            $table->unique(['menu_media_version_id', 'upload_token']);
            $table->index(['menu_media_version_id', 'sort_order', 'id']);
        });

        Schema::table('menus', function (Blueprint $table) {
            $table->string('display_mode', 16)->default('products')->after('currency');
            $table->foreignId('published_media_version_id')->nullable()->after('display_mode')->constrained('menu_media_versions')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('menus', function (Blueprint $table) {
            $table->dropConstrainedForeignId('published_media_version_id');
            $table->dropColumn('display_mode');
        });
        Schema::dropIfExists('menu_media_pages');
        Schema::dropIfExists('menu_media_versions');
    }
};
