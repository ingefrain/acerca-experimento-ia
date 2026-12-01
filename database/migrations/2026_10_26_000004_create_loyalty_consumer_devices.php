<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('loyalty_bindings', fn (Blueprint $t) => $t->unique(['organization_id', 'loyalty_customer_id', 'id'], 'lb_device_owner'));
        Schema::create('loyalty_consumer_devices', function (Blueprint $t) {
            $t->id();
            $t->foreignId('organization_id')->constrained()->restrictOnDelete();
            $t->foreignId('loyalty_customer_id');
            $t->foreignId('loyalty_binding_id')->unique();
            $t->foreign(['organization_id', 'loyalty_customer_id'])->references(['organization_id', 'id'])->on('loyalty_customers')->restrictOnDelete();
            $t->foreign(['organization_id', 'loyalty_customer_id', 'loyalty_binding_id'], 'lcd_binding_owner')->references(['organization_id', 'loyalty_customer_id', 'id'])->on('loyalty_bindings')->restrictOnDelete();
            $t->string('token_hash', 64)->unique();
            $t->timestampTz('enrolled_at');
            $t->timestampTz('issued_at');
            $t->timestampTz('expires_at');
            $t->unsignedInteger('generation')->default(1);
            $t->uuid('last_rotation_key')->nullable();
            $t->timestampTz('last_used_at')->nullable();
            $t->timestampTz('revoked_at')->nullable();
            $t->foreignId('revoked_by')->nullable()->constrained('users')->restrictOnDelete();
            $t->string('revocation_reason', 32)->nullable();
            $t->timestampsTz();
            $t->index(['organization_id', 'loyalty_customer_id']);
        });
        DB::statement('CREATE UNIQUE INDEX lcd_active_owner ON loyalty_consumer_devices (organization_id,loyalty_customer_id) WHERE revoked_at IS NULL');
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE loyalty_consumer_devices ADD CONSTRAINT lcd_valid CHECK (generation > 0 AND expires_at > issued_at AND expires_at <= issued_at + interval '180 days' AND token_hash ~ '^[0-9a-f]{64}$')");
        } elseif (DB::getDriverName() === 'sqlite') {
            $valid = "NEW.generation > 0 AND datetime(NEW.expires_at) > datetime(NEW.issued_at)
                AND datetime(NEW.expires_at) <= datetime(NEW.issued_at, '+180 days')
                AND length(NEW.token_hash) = 64 AND NEW.token_hash NOT GLOB '*[^0-9a-f]*'";
            DB::statement("CREATE TRIGGER lcd_valid_insert BEFORE INSERT ON loyalty_consumer_devices WHEN NOT ($valid) BEGIN SELECT RAISE(ABORT, 'lcd_valid'); END");
            DB::statement("CREATE TRIGGER lcd_valid_update BEFORE UPDATE ON loyalty_consumer_devices WHEN NOT ($valid) BEGIN SELECT RAISE(ABORT, 'lcd_valid'); END");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('loyalty_consumer_devices');
        Schema::table('loyalty_bindings', fn (Blueprint $t) => $t->dropUnique('lb_device_owner'));
    }
};
