<?php
namespace Tests\Postgres;
use App\Attendance\{LaborAttendance,LaborCenters,LaborAuthorities};
use App\Attendance\Schedules\LaborSchedules;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\Concerns\CreatesSchedules509;
use Tests\Support\Da01aPostgresEnvironment;
use Tests\TestCase;
class LaborSchedules509PostgresTest extends TestCase {
 use CreatesSchedules509;
 private array $workers=[];private array $f;
 protected function setUp():void {
  if(!getenv('LABOR502_PG_MANIFEST'))$this->markTestSkipped('Requires the isolated PostgreSQL 18.7 lab.');
  parent::setUp();Da01aPostgresEnvironment::verify(DB::connection()->getPdo());$this->artisan('migrate:fresh',['--force'=>true])->assertExitCode(0);$this->f=$this->schedulesFixture();
 }
 protected function tearDown():void{foreach($this->workers as $p)if($p->isRunning())$p->stop(0);parent::tearDown();}
 private function hold(string $table,int $id):void{DB::beginTransaction();DB::table($table)->where('id',$id)->lockForUpdate()->first();}
 private function worker(array $extra,bool $wait=true):Process {
  $f=$this->f;$name='schedule509_'.bin2hex(random_bytes(5));$input=$extra+['operation'=>'save','actor'=>$this->responsible->id,'org'=>$f['e']->organization_id,'organizations'=>[$this->employerA->id,$this->employerB->id],'name'=>$name,'now'=>now()->toIso8601String(),'secret'=>$f['credential']['secret']];
  $p=new Process([PHP_BINARY,base_path('tests/Support/schedules509-pg-worker.php'),json_encode($input)],base_path(),null,null,50);$this->workers[]=$p;$p->start();if(!$wait)return $p;$end=microtime(true)+20;
  do{DB::select('SELECT pg_stat_clear_snapshot()');if(DB::selectOne("SELECT count(*) n FROM pg_stat_activity WHERE application_name=? AND wait_event_type='Lock'",[$name])->n>0){$this->assertTrue($p->isRunning());return $p;}if(!$p->isRunning())$this->fail($p->getOutput().$p->getErrorOutput());usleep(20000);}while(microtime(true)<$end);$this->fail('Worker did not reach expected lock.');
 }
 private function results(Process ...$ps):array {$out=[];foreach($ps as $p){$p->wait();$this->assertSame(0,$p->getExitCode(),$p->getErrorOutput());$out[]=json_decode($p->getOutput(),true,flags:JSON_THROW_ON_ERROR)['status'];}sort($out);return $out;}
 private function data(string $kind='entry',?string $uuid=null):array {$f=$this->f;return ['context'=>LaborAttendance::context($f['e']->organization_id,$f['e']->id,$f['l']->id),'command_id'=>$uuid??(string)Str::uuid(),'employment_id'=>$f['period']->id,'plate'=>$f['plate']->public_id,'plate_assignment_id'=>LaborCenters::publicPlate($f['plate']->public_id)[1]->id,'kind'=>$kind];}
 public function test_h509_17_competing_assignments_require_fresh_preview():void {
  $f=$this->f;$s=app(LaborSchedules::class);$a=$this->command509($f);$b=$this->command509($f);$pa=$s->preview($this->responsible,$f['e']->organization_id,$a);$pb=$s->preview($this->responsible,$f['e']->organization_id,$b);$this->hold('organizations',$f['e']->organization_id);
  try{$x=$this->worker(['data'=>$a,'preview'=>$pa['token']]);$y=$this->worker(['data'=>$b,'preview'=>$pb['token']]);}finally{DB::commit();}$this->assertSame([200,409],$this->results($x,$y));$this->assertSame(1,DB::table('labor_schedule_assignments')->count());
 }
 public function test_h509_20_concurrent_same_command_is_idempotent():void {
  $f=$this->f;$d=$this->command509($f);$p=app(LaborSchedules::class)->preview($this->responsible,$f['e']->organization_id,$d);$this->hold('organizations',$f['e']->organization_id);try{$a=$this->worker(['data'=>$d,'preview'=>$p['token']]);$b=$this->worker(['data'=>$d,'preview'=>$p['token']]);}finally{DB::commit();}$this->assertSame([200,200],$this->results($a,$b));$this->assertSame(1,DB::table('labor_schedule_changes')->count());
 }
 public function test_h509_18_entry_wins_against_today_assignment():void {
  $f=$this->f;$d=$this->command509($f);$p=app(LaborSchedules::class)->preview($this->responsible,$f['e']->organization_id,$d);$this->hold('employments',$f['period']->id);
  try{$a=$this->worker(['data'=>$d,'preview'=>$p['token']]);$this->mark509($f,'entry');}finally{DB::commit();}$this->assertSame([409],$this->results($a));$this->assertSame(0,DB::table('labor_schedule_assignments')->count());$this->assertSame(1,DB::table('labor_attendance_schedule_contexts')->count());
 }
 public function test_h509_19_concurrent_entry_retry_and_breaks_keep_single_context():void {
  $f=$this->f;$this->save509($f,$this->command509($f));$data=$this->data();$this->hold('users',$f['u']->id);try{$a=$this->worker(['operation'=>'mark','data'=>$data]);$b=$this->worker(['operation'=>'mark','data'=>$data]);}finally{DB::commit();}$this->assertSame([200,200],$this->results($a,$b));$this->assertSame(1,DB::table('labor_attendance_schedule_contexts')->count());
  $this->hold('users',$f['u']->id);try{$a=$this->worker(['operation'=>'mark','data'=>$this->data('break_start')]);$b=$this->worker(['operation'=>'mark','data'=>$this->data('break_start')]);}finally{DB::commit();}$this->assertSame([200,200],$this->results($a,$b));$this->assertSame(1,DB::table('labor_attendance_commands')->where('kind','break_start')->where('result','applied')->count());
 }
 public function test_h509_17_direct_sql_concurrent_overlap_is_rejected():void {
  $f=$this->f;$this->save509($f,$this->command509($f));$row=(array)DB::table('labor_schedule_assignments')->first();unset($row['id']);$this->hold('employments',$f['period']->id);try{$a=$this->worker(['operation'=>'sql','data'=>$row]);$b=$this->worker(['operation'=>'sql','data'=>$row]);}finally{DB::commit();}$this->assertSame([409,409],$this->results($a,$b));$this->assertSame(1,DB::table('labor_schedule_assignments')->count());
 }
 public function test_h509_22_revocation_wins_against_waiting_management():void {
  $f=$this->f;$d=$this->command509($f);$p=app(LaborSchedules::class)->preview($this->responsible,$f['e']->organization_id,$d);$id=DB::table('labor_authorities')->where('capability','schedules.assign')->value('id');$this->hold('labor_authorities',$id);try{$a=$this->worker(['data'=>$d,'preview'=>$p['token']]);app(LaborAuthorities::class)->revoke($this->dual,$f['e']->organization_id,$id);}finally{DB::commit();}$this->assertSame([403],$this->results($a));$this->assertSame(0,DB::table('labor_schedule_changes')->count());
 }
 public function test_h509_18_assignment_wins_before_waiting_entry():void {
  $f=$this->f;$d=$this->command509($f);$p=app(LaborSchedules::class)->preview($this->responsible,$f['e']->organization_id,$d);$this->hold('employments',$f['period']->id);
  try{$a=$this->worker(['operation'=>'mark','data'=>$this->data()]);app(LaborSchedules::class)->execute($this->responsible,$f['e']->organization_id,$d,$p['token']);}finally{DB::commit();}$this->assertSame([200],$this->results($a));$this->assertNotNull(DB::table('labor_attendance_schedule_contexts')->value('version_id'));$this->assertEquals(3600,$this->summary509($f)['remaining_seconds']);
 }
}
