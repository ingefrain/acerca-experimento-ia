<?php
namespace Tests\Feature;
use App\Attendance\{LaborAttendance,LaborCenters};
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concerns\CreatesFirstAttendance;
use Tests\TestCase;
class LaborBreakMigrationTest extends TestCase {
 use CreatesFirstAttendance;
 protected function tearDown():void {
  try{if($this->app)$this->artisan('migrate:fresh',['--force'=>true])->assertExitCode(0);}finally{parent::tearDown();}
 }
 public function test_upgrade_preserves_old_originals_open_stream_and_immutable_triggers():void{
  $paths=collect(glob(database_path('migrations/*.php')))->filter(fn($p)=>basename($p)<'2026_11_29_000024')->reject(fn($p)=>preg_match('/0000(19|20|21|22|23)_/',basename($p)))->map(fn($p)=>'database/migrations/'.basename($p))->values()->all();
  $this->artisan('migrate:fresh',['--force'=>true,'--path'=>$paths])->assertExitCode(0);
  $f=$this->flowFixtures();$org=$f['e']->organization_id;
  // An actual 000018-shaped entry, before the new column/kinds exist.
  $id=DB::table('labor_attendance_commands')->insertGetId(['organization_id'=>$org,'employee_id'=>$f['e']->id,'employment_id'=>$f['period']->id,'employer_entity_id'=>$f['employer']->id,'user_id'=>$f['u']->id,'link_id'=>$f['l']->id,'credential_id'=>$f['credential']['id'],'command_id'=>(string)Str::uuid(),'payload_hash'=>str_repeat('a',64),'kind'=>'entry','result'=>'applied','reason'=>'entry_opened','center_id'=>$f['center'],'point_id'=>$f['point'],'plate_assignment_id'=>LaborCenters::publicPlate($f['plate']->public_id)[1]->id,'policy_id'=>$f['policy'],'center_assignment_id'=>$f['assignment'],'received_at'=>now(),'persisted_at'=>now(),'receipt_json'=>'{"legacy":true}']);
  DB::table('labor_attendance_streams')->insert(['organization_id'=>$org,'employee_id'=>$f['e']->id,'employment_id'=>$f['period']->id,'open_command_id'=>$id,'center_id'=>$f['center'],'local_date'=>now()->toDateString(),'revision'=>1]);
  $before=(array)DB::table('labor_attendance_commands')->first();
  $this->artisan('migrate',['--force'=>true,'--path'=>collect(glob(database_path('migrations/*.php')))->filter(fn($p)=>basename($p)<'2026_11_29_000024')->reject(fn($p)=>preg_match('/00002[23]_/',basename($p)))->map(fn($p)=>'database/migrations/'.basename($p))->values()->all()])->assertExitCode(0);
  $this->assertSame(82,DB::table('migrations')->count());
  $this->assertSame($before,(array)DB::table('labor_attendance_commands')->first());
  $stream=DB::table('labor_attendance_streams')->first();$this->assertSame($id,$stream->open_command_id);$this->assertNull($stream->break_command_id);$this->assertSame(1,$stream->revision);
  $input=['context'=>LaborAttendance::context($org,$f['e']->id,$f['l']->id),'command_id'=>(string)Str::uuid(),'employment_id'=>$f['period']->id,'plate'=>$f['plate']->public_id,'plate_assignment_id'=>LaborCenters::publicPlate($f['plate']->public_id)[1]->id,'kind'=>'break_start'];
  $this->assertSame('applied',app(LaborAttendance::class)->mark($org,$f['credential']['secret'],$input)->result);
  $this->assertSame($before,(array)DB::table('labor_attendance_commands')->where('id',$id)->first());
  if(DB::getDriverName()==='sqlite')$this->assertSame([],DB::select('PRAGMA foreign_key_check'));
  $this->expectException(\Illuminate\Database\QueryException::class);DB::table('labor_attendance_commands')->where('id',$id)->delete();
 }
}
