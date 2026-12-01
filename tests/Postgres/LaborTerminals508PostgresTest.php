<?php
namespace Tests\Postgres;
use App\Attendance\{LaborAttendance,LaborBinding,LaborCenters,LaborPrivacy};
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\Concerns\CreatesTerminals508;
use Tests\Support\Da01aPostgresEnvironment;
use Tests\TestCase;
class LaborTerminals508PostgresTest extends TestCase {
 use CreatesTerminals508;
 private array $workers=[];private array $f;
 protected function setUp():void {
  if(!getenv('LABOR502_PG_MANIFEST'))$this->markTestSkipped('Requires isolated integrated PostgreSQL runner.');
  parent::setUp();Da01aPostgresEnvironment::verify(DB::connection()->getPdo());
  $this->artisan('migrate:fresh',['--force'=>true])->assertExitCode(0);$this->f=$this->terminalFixtures();
 }
 protected function tearDown():void {foreach($this->workers as $p)if($p->isRunning())$p->stop(0);parent::tearDown();}
 private function data():array {return $this->terminalData($this->terminalContext($this->f));}
 private function hold(string $table,int $id):void {DB::beginTransaction();DB::table($table)->where('id',$id)->lockForUpdate()->first();}
 private function worker(array $extra,bool $waiting=true):Process {
  $f=$this->f;$name='flow506_'.bin2hex(random_bytes(5));$input=$extra+['operation'=>'terminal','data'=>$extra['data']??$this->data(),'secret'=>$f['terminal']['secret'],'actor'=>$f['u']->id,'organization'=>$f['e']->organization_id,'organizations'=>[$this->employerA->id,$this->employerB->id],'name'=>$name];
  $p=new Process([PHP_BINARY,base_path('tests/Support/terminals508-pg-worker.php'),json_encode($input)],base_path(),null,null,50);$this->workers[]=$p;$p->start();
  if(!$waiting)return $p;$end=microtime(true)+20;
  do{DB::select('SELECT pg_stat_clear_snapshot()');if(DB::selectOne("SELECT count(*) n FROM pg_stat_activity WHERE application_name=? AND wait_event_type='Lock'",[$name])->n>0){$this->assertTrue($p->isRunning());return $p;}if(!$p->isRunning())$this->fail($p->getOutput().$p->getErrorOutput());usleep(20000);}while(microtime(true)<$end);
  $this->fail('Independent worker did not reach expected database lock.');
 }
 private function results(Process ...$ps):array {
  $out=[];foreach($ps as $p){$p->wait();$this->assertSame(0,$p->getExitCode(),$p->getErrorOutput().$p->getOutput());$out[]=json_decode($p->getOutput(),true,flags:JSON_THROW_ON_ERROR)['status'];}sort($out);return $out;
 }

 public function test_same_command_races_create_one_original():void {
  $d=$this->data();$this->hold('labor_terminals',$this->f['terminal']['id']);try{$a=$this->worker(['data'=>$d]);$b=$this->worker(['data'=>$d]);}finally{DB::commit();}
  $this->assertSame([200,200],$this->results($a,$b));$this->assertDatabaseCount('labor_attendance_commands',1);$this->assertDatabaseCount('labor_terminal_captures',1);$this->assertSame(1,DB::table('labor_attendance_streams')->value('revision'));
 }
 public function test_terminal_revocation_wins_over_waiting_command():void {
  $d=$this->data();$this->hold('labor_terminals',$this->f['terminal']['id']);try{$a=$this->worker(['data'=>$d]);DB::table('labor_terminals')->where('id',$this->f['terminal']['id'])->update(['revoked_at'=>now()]);}finally{DB::commit();}
  $this->assertSame([403],$this->results($a));$this->assertDatabaseCount('labor_attendance_commands',0);
 }
 public function test_pin_reset_wins_over_waiting_command():void {
  $d=$this->data();$f=$this->f;DB::beginTransaction();DB::table('labor_terminal_pins')->where('organization_id',$f['e']->organization_id)->where('employee_id',$f['e']->id)->lockForUpdate()->first();
  try{$a=$this->worker(['data'=>$d]);DB::table('labor_terminal_pins')->where('employee_id',$f['e']->id)->update(['revision'=>2]);}finally{DB::commit();}
  $this->assertSame([403],$this->results($a));$this->assertDatabaseCount('labor_attendance_commands',0);
 }
 public function test_personal_and_terminal_entry_race_share_one_stream():void {
  $f=$this->f;$d=$this->data();$this->hold('employments',$f['period']->id);
  try{$a=$this->worker(['data'=>$d]);$b=$this->worker(['operation'=>'mark','data'=>$this->personalData($f),'secret'=>$f['credential']['secret']]);}finally{DB::commit();}
  $this->assertSame([200,200],$this->results($a,$b));$this->assertSame(['applied','pending_review'],DB::table('labor_attendance_commands')->orderBy('result')->pluck('result')->all());$this->assertSame(1,DB::table('labor_attendance_streams')->value('revision'));
 }
}
