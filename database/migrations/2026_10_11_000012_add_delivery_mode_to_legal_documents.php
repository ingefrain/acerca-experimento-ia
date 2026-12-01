<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void { Schema::table('legal_documents', fn (Blueprint $table) => $table->enum('delivery_mode', ['internal', 'external'])->default('internal')); }
    public function down(): void { Schema::table('legal_documents', fn (Blueprint $table) => $table->dropColumn('delivery_mode')); }
};
