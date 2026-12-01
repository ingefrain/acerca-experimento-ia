<?php
namespace Tests\Feature;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreatesJourneys510;
use Tests\TestCase;
class LaborJourneys510MigrationTest extends TestCase {
 use CreatesJourneys510;
 protected function tearDown():void {try{if($this->app)$this->artisan('migrate:fresh',['--force'=>true])->assertExitCode(0);}finally{parent::tearDown();}}
 public function test_upgrade_84_to_86_preserves_originals_receipts_context_and_open_break():void {
  $paths=collect(glob(database_path('migrations/*.php')))->filter(fn($p)=>basename($p)<'2026_11_29_000024')->map(fn($p)=>'database/migrations/'.basename($p))->values()->all();$this->assertCount(84,$paths);$this->artisan('migrate:fresh',['--force'=>true,'--path'=>$paths])->assertExitCode(0);$f=$this->schedulesFixture();$this->save509($f,$this->command509($f));$this->mark509($f,'entry');$this->mark509($f,'break_start');$before=[];foreach(['labor_attendance_commands','labor_attendance_schedule_contexts','labor_attendance_streams'] as $t)$before[$t]=DB::table($t)->get()->toJson();
  $this->artisan('migrate',['--force'=>true,'--path'=>collect(glob(database_path('migrations/*.php')))->filter(fn($p)=>basename($p)<'2026_11_29_000026')->map(fn($p)=>'database/migrations/'.basename($p))->values()->all()])->assertExitCode(0);$this->assertSame(86,DB::table('migrations')->count());foreach($before as $t=>$json)$this->assertSame($json,DB::table($t)->get()->toJson());$this->assertDatabaseCount('labor_journey_result_versions',0);$this->mark509($f,'break_end');$this->mark509($f,'exit');$this->assertNull(DB::table('labor_attendance_streams')->value('open_command_id'));if(DB::getDriverName()==='sqlite')$this->assertSame([],DB::select('PRAGMA foreign_key_check'));
 }
}
