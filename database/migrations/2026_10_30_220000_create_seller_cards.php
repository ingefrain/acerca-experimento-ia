<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('seller_card_batches', function (Blueprint $t) {
            $t->id();
            $t->string('name', 100);
            $t->foreignId('seller_id')->constrained('users')->restrictOnDelete();
            $t->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $t->timestamps();
        });
        Schema::create('seller_cards', function (Blueprint $t) {
            $t->id();
            $t->foreignId('batch_id')->constrained('seller_card_batches')->restrictOnDelete();
            $t->string('folio', 40)->unique();
            $t->string('code', 48)->unique();
            $t->string('target_type')->nullable();
            $t->unsignedBigInteger('target_id')->nullable();
            $t->foreignId('organization_id')->nullable()->constrained()->restrictOnDelete();
            $t->unsignedInteger('revision')->default(0);
            $t->timestamps();
        });
        Schema::create('seller_card_changes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('card_id')->constrained('seller_cards')->restrictOnDelete();
            $t->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $t->json('before');
            $t->json('after');
            $t->timestamps();
        });
    }

    public function down(): void
    {
        if (DB::table('seller_cards')->exists()) {
            throw new RuntimeException('No se puede eliminar inventario emitido.');
        }Schema::dropIfExists('seller_card_changes');
        Schema::dropIfExists('seller_cards');
        Schema::dropIfExists('seller_card_batches');
    }
};
