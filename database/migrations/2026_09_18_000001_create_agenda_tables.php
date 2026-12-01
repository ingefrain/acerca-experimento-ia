<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('services', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('name');
            $table->text('description')->nullable();
            $table->unsignedInteger('duration_minutes');
            $table->decimal('price', 10, 2)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        Schema::create('staff_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('name');
            $table->string('email')->nullable();
            $table->string('phone')->nullable();
            $table->text('bio')->nullable();
            $table->string('avatar_path')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        Schema::create('service_staff_member', function (Blueprint $table) {
            $table->foreignId('service_id')->constrained()->cascadeOnDelete();
            $table->foreignId('staff_member_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['service_id', 'staff_member_id']);
        });
        Schema::create('working_hours', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('staff_member_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('day_of_week'); // ISO: Monday 1, Sunday 7.
            $table->time('start_time');
            $table->time('end_time');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['staff_member_id', 'day_of_week', 'start_time', 'end_time'], 'working_hours_unique_range');
        });
        Schema::create('schedule_blocks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('staff_member_id')->constrained()->cascadeOnDelete();
            $table->timestampTz('starts_at');
            $table->timestampTz('ends_at');
            $table->string('reason')->nullable();
            $table->timestamps();
            $table->index(['staff_member_id', 'starts_at', 'ends_at']);
        });
        Schema::create('appointments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('service_id')->constrained()->restrictOnDelete();
            $table->foreignId('staff_member_id')->constrained()->restrictOnDelete();
            $table->string('customer_name');
            $table->string('customer_phone', 40);
            $table->string('customer_email')->nullable();
            $table->timestampTz('starts_at');
            $table->timestampTz('ends_at');
            $table->unsignedInteger('duration_minutes');
            $table->string('status')->default('pending');
            $table->string('source')->default('web');
            $table->text('notes')->nullable();
            $table->string('public_reference', 64)->nullable()->unique();
            $table->timestamps();
            $table->index(['staff_member_id', 'status', 'starts_at', 'ends_at'], 'appointments_availability_index');
            $table->index(['organization_id', 'starts_at']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE services ADD CONSTRAINT services_duration_positive CHECK (duration_minutes > 0)');
            DB::statement('ALTER TABLE working_hours ADD CONSTRAINT working_hours_valid CHECK (day_of_week BETWEEN 1 AND 7 AND start_time < end_time)');
            DB::statement('ALTER TABLE schedule_blocks ADD CONSTRAINT schedule_blocks_valid CHECK (starts_at < ends_at)');
            DB::statement("ALTER TABLE appointments ADD CONSTRAINT appointments_valid CHECK (starts_at < ends_at AND duration_minutes > 0 AND status IN ('pending','confirmed','cancelled','completed','no_show'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('appointments');
        Schema::dropIfExists('schedule_blocks');
        Schema::dropIfExists('working_hours');
        Schema::dropIfExists('service_staff_member');
        Schema::dropIfExists('staff_members');
        Schema::dropIfExists('services');
    }
};
