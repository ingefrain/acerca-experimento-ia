<?php
namespace Tests\Postgres;
use App\Attendance\Journeys\JourneyCalculator;
use App\Attendance\{LaborAttendance,LaborCenters};
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\Concerns\CreatesJourneys510;
use Tests\TestCase;
class LaborJourneys510PostgresTest extends TestCase {
 use CreatesJourneys510;
 private array $workers=[];private array $f;
 protected function setUp():void {if(!getenv('LABOR502_PG_MANIFEST'))$this->markTestSkipped('Requires owned disposable cluster.');parent::setUp();\Tests\Support\Da01aPostgresEnvironment::verify(DB::connection()->getPdo());$this->artisan('migrate:fresh',['--force'=>true])->assertExitCode(0);$this->f=$this->journeyFixture();$this->at509('08:00');$this->mark509($this->f,'entry');}
 protected function tearDown():void {foreach($this->workers as $p)if($p->isRunning())$p->stop(0);parent::tearDown();}
 private function worker(array $extra=[]):Process {
  $f=$this->f;$name='journey510_'.bin2hex(random_bytes(5));$d=$extra+['operation'=>'calculate','org'=>$f['e']->organization_id,'employment'=>$f['period']->id,'actor'=>$this->responsible->id,'organizations'=>[$this->employerA->id,$this->employerB->id],'name'=>$name,'at'=>'2026-12-01T23:00:00Z'];$p=new Process([PHP_BINARY,base_path('tests/Support/journeys510-pg-worker.php'),json_encode($d)],base_path(),null,null,50);$this->workers[]=$p;$p->start();$end=microtime(true)+20;
  do{DB::select('SELECT pg_stat_clear_snapshot()');if(DB::selectOne("SELECT count(*) n FROM pg_stat_activity WHERE application_name=? AND wait_event_type='Lock'",[$name])->n>0){$this->assertTrue($p->isRunning());return $p;}if(!$p->isRunning())$this->fail($p->getErrorOutput().$p->getOutput());usleep(20000);}while(microtime(true)<$end);$this->fail('Worker did not reach the employment lock.');
 }
 private function workerResult(Process $p):array {$p->wait();$this->assertSame(0,$p->getExitCode(),$p->getErrorOutput());return json_decode($p->getOutput(),true,flags:JSON_THROW_ON_ERROR);}
 private function hold():void {DB::beginTransaction();DB::table('employments')->where('id',$this->f['period']->id)->lockForUpdate()->first();}
 public function test_two_recalculations_create_one_version_per_input_set():void {$this->hold();try{$a=$this->worker();$b=$this->worker();}finally{DB::commit();}$ra=$this->workerResult($a);$rb=$this->workerResult($b);$this->assertSame(200,$ra['status']);$this->assertSame($ra,$rb);$this->assertDatabaseCount('labor_journey_result_versions',2);$this->assertDatabaseCount('labor_calculation_policy_versions',1);}
 public function test_mark_and_recalculation_keep_coherent_versions_and_recover_latest():void {
  $f=$this->f;$this->hold();try{$a=$this->worker();$data=['context'=>LaborAttendance::context($f['e']->organization_id,$f['e']->id,$f['l']->id),'command_id'=>(string)\Illuminate\Support\Str::uuid(),'employment_id'=>$f['period']->id,'plate'=>$f['plate']->public_id,'plate_assignment_id'=>LaborCenters::publicPlate($f['plate']->public_id)[1]->id,'kind'=>'exit'];$b=$this->worker(['operation'=>'mark','data'=>$data,'secret'=>$f['credential']['secret']]);}finally{DB::commit();}
  $this->assertSame(200,$this->workerResult($a)['status']);$this->assertSame(200,$this->workerResult($b)['status']);$ids=$this->calculate510($f);$this->assertSame('complete',$this->output510($ids)['status']);$this->assertSame(32400,$this->output510($ids)['elapsed_seconds']);foreach(DB::table('labor_journey_result_versions')->get() as $v)$this->assertTrue(app(JourneyCalculator::class)->reproduce($v));$this->assertDatabaseCount('labor_attendance_commands',2);
 }
 public function test_revocation_before_lock_release_prevents_calculation():void {$this->hold();try{$p=$this->worker();app(\App\Attendance\LaborAuthorities::class)->revoke($this->dual,$this->f['e']->organization_id,DB::table('labor_authorities')->where('capability','journeys.calculate')->value('id'));}finally{DB::commit();}$this->assertSame(403,$this->workerResult($p)['status']);$this->assertDatabaseCount('labor_journey_result_versions',0);}
}
