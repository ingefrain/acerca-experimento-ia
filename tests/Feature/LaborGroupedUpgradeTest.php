<?php
namespace Tests\Feature;
use App\Attendance\LaborAttendance;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreatesTerminals508;
use Tests\TestCase;
class LaborGroupedUpgradeTest extends TestCase {
 use CreatesTerminals508;
 protected function tearDown():void {try{if($this->app)$this->artisan('migrate:fresh',['--force'=>true])->assertExitCode(0);}finally{parent::tearDown();}}
 public function test_direct_80_to_84_keeps_open_break_originals_and_receipts():void {
  $paths=collect(glob(database_path('migrations/*.php')))->filter(fn($p)=>basename($p)<'2026_11_29_000024')->reject(fn($p)=>preg_match('/00002[0-3]_/',basename($p)))->map(fn($p)=>'database/migrations/'.basename($p))->values()->all();$this->assertCount(80,$paths);
  $this->artisan('migrate:fresh',['--force'=>true,'--path'=>$paths])->assertExitCode(0);$f=$this->flowFixtures();$service=app(LaborAttendance::class);$org=$f['e']->organization_id;
  $entryData=$this->personalData($f);$entry=$service->mark($org,$f['credential']['secret'],$entryData);$service->mark($org,$f['credential']['secret'],$this->personalData($f,'break_start'));
  $before=DB::table('labor_attendance_commands')->orderBy('id')->get();$columns=array_keys((array)$before->first());$stream=DB::table('labor_attendance_streams')->first();
  if(DB::getDriverName()==='pgsql'){
   $files=[];foreach(glob(database_path('migrations/2026_11_29_00002[0-3]_*.php')) as $path)$files['database/migrations/'.basename($path)]=hash_file('sha256',$path);ksort($files);
   $history=DB::table('migrations')->orderBy('migration')->get(['migration','batch'])->map(fn($r)=>(array)$r)->all();
   $plan=['before_count'=>80,'after_count'=>84,'migrations_allowed'=>true,'lock_timeout_ms'=>3000,'statement_timeout_ms'=>60000,'migrations'=>$files,'history_sha256'=>hash('sha256',json_encode($history,JSON_THROW_ON_ERROR))];
   $runner=require base_path('scripts/grouped-review/grouped_migrations.php');
   // New local migrations correctly invalidate the OLD publication contract. Preserve that guard.
   try{$runner($this->app,$plan,fn()=>\Tests\Support\Da01aPostgresEnvironment::verify(DB::connection()->getPdo()));$this->fail('Old contract accepted new pending migrations');}catch(\RuntimeException $e){$this->assertSame('PENDING_SET_CHANGED',$e->getMessage());}
   // Reproduce the historical four-file artifact only inside an owned test fixture.
   $original=$this->app->basePath();$fixture=sys_get_temp_dir().'/acerca-historical-migrations-'.bin2hex(random_bytes(8));mkdir($fixture.'/database/migrations',0700,true);
   foreach($files as $name=>$hash)copy($original.'/'.$name,$fixture.'/'.$name);
   try{$this->app->setBasePath($fixture);$result=$runner($this->app,$plan,fn()=>\Tests\Support\Da01aPostgresEnvironment::verify(DB::connection()->getPdo()));}
   finally{$this->app->setBasePath($original);foreach($files as $name=>$hash)unlink($fixture.'/'.$name);rmdir($fixture.'/database/migrations');rmdir($fixture.'/database');rmdir($fixture);}
   $this->assertSame(84,$result['after']);$this->assertTrue($result['same_connection']);
  }else{$this->artisan('migrate',['--force'=>true,'--path'=>collect(glob(database_path('migrations/*.php')))->filter(fn($p)=>basename($p)<'2026_11_29_000024')->map(fn($p)=>'database/migrations/'.basename($p))->values()->all()])->assertExitCode(0);}$this->assertSame(84,DB::table('migrations')->count());
  $this->assertSame($before->toJson(),DB::table('labor_attendance_commands')->select($columns)->orderBy('id')->get()->toJson());$this->assertEquals($stream,DB::table('labor_attendance_streams')->first());
  $this->assertDatabaseCount('labor_attendance_schedule_contexts',0);$this->assertSame($entry->id,$service->mark($org,$f['credential']['secret'],$entryData)->id);
  $this->assertSame($entry->id,$service->receipt($org,$f['credential']['secret'],$entryData['command_id'])->id);
  foreach(['break_end','exit'] as $kind)$this->assertSame('applied',$service->mark($org,$f['credential']['secret'],$this->personalData($f,$kind))->result);
  $this->assertNull(DB::table('labor_attendance_streams')->value('open_command_id'));
  if(DB::getDriverName()==='sqlite')$this->assertSame([],DB::select('PRAGMA foreign_key_check'));
 }
}
