<?php
namespace Tests\Feature;
use Tests\TestCase;
use Tests\Concerns\CreatesJourneys510;
use Illuminate\Support\Facades\DB;
class LaborIncidents511MigrationTest extends TestCase {
 use CreatesJourneys510;
 protected function tearDown():void {try{if($this->app)$this->artisan('migrate:fresh',['--force'=>true])->assertExitCode(0);}finally{parent::tearDown();}}
 public function test_upgrade_86_to_88_keeps_originals_contexts_results_and_open_break():void {
  $paths=collect(glob(database_path('migrations/*.php')))->filter(fn($p)=>basename($p)<'2026_11_29_000026')->map(fn($p)=>'database/migrations/'.basename($p))->values()->all();$this->assertCount(86,$paths);$this->artisan('migrate:fresh',['--force'=>true,'--path'=>$paths])->assertExitCode(0);$f=$this->journeyFixture();$this->cycle510($f,[['08:00','entry'],['12:00','break_start']]);$this->calculate510($f);$before=[];foreach(['labor_attendance_commands','labor_attendance_streams','labor_attendance_schedule_contexts','labor_journey_result_versions','labor_journey_result_inputs','labor_journey_findings','labor_calculation_policy_versions'] as $t)$before[$t]=DB::table($t)->get()->toJson();$this->artisan('migrate',['--force'=>true,'--path'=>collect(glob(database_path('migrations/*.php')))->filter(fn($p)=>basename($p)<'2026_11_29_000028')->map(fn($p)=>'database/migrations/'.basename($p))->values()->all()])->assertExitCode(0);$this->assertSame(88,DB::table('migrations')->count());foreach($before as $t=>$json)$this->assertSame($json,DB::table($t)->get()->toJson());$this->assertDatabaseCount('labor_incidents',0);$this->cycle510($f,[['12:30','break_end'],['17:00','exit']]);$this->assertSame(30600,$this->output510($this->calculate510($f))['net_seconds']);if(DB::getDriverName()==='sqlite')$this->assertSame([],DB::select('PRAGMA foreign_key_check'));
 }
}
