<?php
namespace Tests\Feature;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreatesSchedules509;
use Tests\TestCase;
class LaborGeoTerminalMigrationTest extends TestCase {
 use CreatesSchedules509;
 protected function tearDown():void {try{if($this->app)$this->artisan('migrate:fresh',['--force'=>true])->assertExitCode(0);}finally{parent::tearDown();}}
 public function test_upgrade_82_to_84_preserves_originals_schedule_context_and_open_break():void {
  $paths=collect(glob(database_path('migrations/*.php')))->filter(fn($p)=>basename($p)<'2026_11_29_000024')->reject(fn($p)=>preg_match('/00002[23]_/',basename($p)))->map(fn($p)=>'database/migrations/'.basename($p))->values()->all();$this->assertCount(82,$paths);
  $this->artisan('migrate:fresh',['--force'=>true,'--path'=>$paths])->assertExitCode(0);$f=$this->schedulesFixture();$this->save509($f,$this->command509($f));$uuid=(string)\Illuminate\Support\Str::uuid();$entry=$this->mark509($f,'entry',$uuid);$this->mark509($f,'break_start');
  $before=DB::table('labor_attendance_commands')->orderBy('id')->get();$columns=array_keys((array)$before->first());$stream=DB::table('labor_attendance_streams')->first();$contexts=DB::table('labor_attendance_schedule_contexts')->orderBy('id')->get()->toJson();
  $this->artisan('migrate',['--force'=>true,'--path'=>collect(glob(database_path('migrations/*.php')))->filter(fn($p)=>basename($p)<'2026_11_29_000024')->map(fn($p)=>'database/migrations/'.basename($p))->values()->all()])->assertExitCode(0);$this->assertSame(84,DB::table('migrations')->count());$this->assertSame($before->toJson(),DB::table('labor_attendance_commands')->select($columns)->orderBy('id')->get()->toJson());$this->assertEquals($stream,DB::table('labor_attendance_streams')->first());$this->assertSame($contexts,DB::table('labor_attendance_schedule_contexts')->orderBy('id')->get()->toJson());
  $this->assertSame(['personal'],DB::table('labor_attendance_commands')->distinct()->pluck('capture_method')->all());$this->assertSame($entry->id,$this->mark509($f,'entry',$uuid)->id);$this->assertSame('applied',$this->mark509($f,'break_end')->result);$this->assertSame('applied',$this->mark509($f,'exit')->result);
  $this->denied509(fn()=>DB::table('labor_attendance_commands')->where('id',$entry->id)->update(['user_id'=>null]));$this->denied509(fn()=>DB::table('labor_attendance_schedule_contexts')->where('origin_entry_id',$entry->id)->delete());
  if(DB::getDriverName()==='sqlite'){$this->assertSame([],DB::select('PRAGMA foreign_key_check'));$this->assertSame(1,(int)DB::selectOne('PRAGMA foreign_keys')->foreign_keys);}
 }
}
