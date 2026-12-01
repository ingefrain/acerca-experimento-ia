<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->enum('internal_role', ['commercial_executive'])->nullable());
        Schema::table('account_activations', fn (Blueprint $table) => $table->unsignedBigInteger('organization_id')->nullable()->change());
        foreach (['organizations', 'charges'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete());
        }
    }

    public function down(): void
    {
        if (\Illuminate\Support\Facades\DB::table('account_activations')->whereNull('organization_id')->exists()) {
            throw new RuntimeException('Internal invitations must be preserved; rollback refused.');
        }
        Schema::table('account_activations', fn (Blueprint $table) => $table->unsignedBigInteger('organization_id')->nullable(false)->change());
        foreach (['organizations', 'charges'] as $name) {
            Schema::table($name, function (Blueprint $table) { $table->dropForeign(['created_by']); $table->dropColumn('created_by'); });
        }
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('internal_role'));
    }
};
