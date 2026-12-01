<?php
namespace Tests\Feature;
use Tests\TestCase;
use Tests\Concerns\CreatesOfflineCapture;
use Illuminate\Support\Facades\DB;
class WebPushMigrationTest extends TestCase {
 use CreatesOfflineCapture;
 protected function tearDown():void{try{if($this->app)$this->artisan('migrate:fresh',['--force'=>true])->assertExitCode(0);}finally{parent::tearDown();}}
 public function test_90_to_91_preserves_originals_and_offline_authorization():void{$paths=collect(glob(database_path('migrations/*.php')))->filter(fn($p)=>basename($p)<'2026_11_29_000030')->map(fn($p)=>'database/migrations/'.basename($p))->values()->all();$this->assertCount(90,$paths);$this->artisan('migrate:fresh',['--force'=>true,'--path'=>$paths])->assertExitCode(0);$f=$this->offlineFixture();$this->uploadOffline($f,[$this->offlineItem($f,'entry','08:00')]);$before=[];foreach(['labor_offline_authorizations','labor_offline_declarations','labor_attendance_commands','labor_attendance_streams'] as $t)$before[$t]=DB::table($t)->get()->toJson();$this->artisan('migrate',['--force'=>true,'--path'=>['database/migrations/2026_11_29_000030_create_scoped_web_push_foundation.php']])->assertExitCode(0);$this->assertSame(91,DB::table('migrations')->count());foreach($before as $t=>$json)$this->assertSame($json,DB::table($t)->get()->toJson());$this->assertDatabaseCount('push_subscriptions',0);$this->assertDatabaseCount('push_notices',0);}
}
