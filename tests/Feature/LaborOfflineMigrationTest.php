<?php
namespace Tests\Feature;
use Tests\TestCase;
use Tests\Concerns\CreatesIncidents511;
use Illuminate\Support\Facades\DB;
class LaborOfflineMigrationTest extends TestCase {
 use CreatesIncidents511;
 protected function tearDown():void{try{if($this->app)$this->artisan('migrate:fresh',['--force'=>true])->assertExitCode(0);}finally{parent::tearDown();}}
 public function test_upgrade_88_to_90_preserves_originals_and_historical_v2():void{$paths=collect(glob(database_path('migrations/*.php')))->filter(fn($p)=>basename($p)<'2026_11_29_000028')->map(fn($p)=>'database/migrations/'.basename($p))->values()->all();$this->assertCount(88,$paths);$this->artisan('migrate:fresh',['--force'=>true,'--path'=>$paths])->assertExitCode(0);$f=$this->incidentFixture();$this->cycle510($f,[['08:00','entry']]);$this->calculate510($f);$this->at509('18:00');$proposal=$this->proposal511($f,[$this->event511($f,'exit','17:00')]);$this->admit511($f,$proposal);$before=[];foreach(['labor_attendance_commands','labor_attendance_streams','labor_attendance_schedule_contexts','labor_journey_result_versions','labor_journey_result_inputs','labor_adjustment_proposals','labor_adjustment_decisions'] as $t)$before[$t]=DB::table($t)->get()->toJson();$this->artisan('migrate',['--force'=>true,'--path'=>collect(glob(database_path('migrations/*.php')))->filter(fn($p)=>basename($p)<'2026_11_29_000030')->map(fn($p)=>'database/migrations/'.basename($p))->values()->all()])->assertExitCode(0);$this->assertSame(90,DB::table('migrations')->count());foreach($before as $t=>$json)$this->assertSame($json,DB::table($t)->get()->toJson());foreach(DB::table('labor_journey_result_versions')->get() as $r)$this->assertTrue(app(\App\Attendance\Journeys\JourneyCalculator::class)->reproduce($r));$this->assertDatabaseCount('labor_offline_declarations',0);}
}
