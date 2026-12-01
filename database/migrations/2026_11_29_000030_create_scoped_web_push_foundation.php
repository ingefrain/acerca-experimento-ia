<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void{
  Schema::create('push_subscriptions',function(Blueprint $t){$t->id();$t->foreignId('organization_id')->constrained();$t->foreignId('user_id')->constrained();$t->string('device_hash',64);$t->string('endpoint_hash',64);$t->text('subscription_cipher');$t->unsignedInteger('credential_version');$t->string('label',80);$t->boolean('simulated');$t->unsignedInteger('revision')->default(1);$t->timestampTz('expires_at');$t->timestampTz('revoked_at')->nullable();$t->timestampsTz();$t->unique(['organization_id','endpoint_hash']);$t->index(['device_hash','user_id']);$t->unique(['organization_id','user_id','id']);});
  Schema::create('push_preferences',function(Blueprint $t){$t->id();$t->foreignId('organization_id')->constrained();$t->foreignId('user_id')->constrained();$t->string('category',24);$t->string('topic',40);$t->boolean('enabled')->default(false);$t->unsignedSmallInteger('advance_minutes')->default(15);$t->timestampsTz();$t->unique(['organization_id','user_id','category','topic']);});
  Schema::create('push_notices',function(Blueprint $t){$t->uuid('id')->primary();$t->foreignId('organization_id')->constrained();$t->foreignId('user_id')->constrained();$t->string('category',24);$t->string('topic',40);$t->unsignedBigInteger('subject_id');$t->string('logical_key',64)->unique();$t->timestampTz('expires_at');$t->timestampTz('created_at');$t->unique(['organization_id','user_id','id']);});
  Schema::create('push_deliveries',function(Blueprint $t){$t->id();$t->foreignId('organization_id');$t->foreignId('user_id');$t->uuid('notice_id');$t->unsignedBigInteger('subscription_id');$t->string('status',32);$t->unsignedInteger('attempts')->default(0);$t->unsignedInteger('revision')->default(1);$t->timestampsTz();$t->foreign(['organization_id','user_id','notice_id'])->references(['organization_id','user_id','id'])->on('push_notices');$t->foreign(['organization_id','user_id','subscription_id'])->references(['organization_id','user_id','id'])->on('push_subscriptions');$t->unique(['notice_id','subscription_id']);});
 }
 public function down():void{throw new RuntimeException('Notification history requires reviewed forward recovery.');}
};
