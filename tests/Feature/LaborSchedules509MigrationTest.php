<?php
namespace Tests\Feature;
use App\Attendance\Schedules\{LaborSchedules,ScheduleDefinition,ScheduleProjection};
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreatesSchedules509;
use Tests\TestCase;
class LaborSchedules509MigrationTest extends TestCase {
 use CreatesSchedules509;
 protected function tearDown():void {try{if($this->app)$this->artisan('migrate:fresh',['--force'=>true])->assertExitCode(0);}finally{parent::tearDown();}}
 public function test_upgrade_80_to_82_preserves_originals_open_shift_and_retry():void {
  $paths=collect(glob(database_path('migrations/*.php')))->filter(fn($p)=>basename($p)<'2026_11_29_000024')->reject(fn($p)=>preg_match('/00002[0-3]_/',basename($p)))->map(fn($p)=>'database/migrations/'.basename($p))->values()->all();
  $this->assertCount(80,$paths);$this->artisan('migrate:fresh',['--force'=>true,'--path'=>$paths])->assertExitCode(0);$this->assertSame(80,DB::table('migrations')->count());
  $this->travelTo(\Carbon\Carbon::parse('2026-12-01 06:00','America/Mexico_City'));$f=$this->flowFixtures();$uuid=(string)\Illuminate\Support\Str::uuid();$entry=$this->mark509($f,'entry',$uuid);$this->mark509($f,'break_start');
  $before=DB::table('labor_attendance_commands')->orderBy('id')->get()->toJson();$stream=DB::table('labor_attendance_streams')->first();
  $this->artisan('migrate',['--force'=>true,'--path'=>collect(glob(database_path('migrations/*.php')))->filter(fn($p)=>basename($p)<'2026_11_29_000024')->reject(fn($p)=>preg_match('/00002[23]_/',basename($p)))->map(fn($p)=>'database/migrations/'.basename($p))->values()->all()])->assertExitCode(0);$this->assertSame(82,DB::table('migrations')->count());$this->assertSame($before,DB::table('labor_attendance_commands')->orderBy('id')->get()->toJson());$this->assertEquals($stream,DB::table('labor_attendance_streams')->first());
  config(['attendance.schedules_enabled'=>true]);$this->assertSame('legacy',$this->summary509($f)['resolution']);$this->assertSame($entry->id,$this->mark509($f,'entry',$uuid)->id);$this->assertSame(0,DB::table('labor_attendance_schedule_contexts')->count());$this->at509('06:20');$this->assertSame('applied',$this->mark509($f,'break_end')->result);$this->mark509($f,'exit');$this->mark509($f,'entry');$this->assertFalse($this->summary509($f)['complete']);
  $this->assertSame(1,DB::table('labor_attendance_schedule_contexts')->count());$this->denied509(fn()=>DB::table('labor_attendance_commands')->where('id',$entry->id)->delete());
  if(DB::getDriverName()==='sqlite')$this->assertSame([],DB::select('PRAGMA foreign_key_check'));
 }
}
