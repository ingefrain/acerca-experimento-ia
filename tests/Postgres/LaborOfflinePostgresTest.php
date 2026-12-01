<?php
namespace Tests\Postgres;
use App\Attendance\Journeys\JourneyCalculator;
use App\Attendance\{LaborAttendance,LaborCenters};
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\Concerns\CreatesOfflineCapture;
use Tests\TestCase;
class LaborOfflinePostgresTest extends TestCase {
 use CreatesOfflineCapture;
 private array $workers=[];private array $f;
 protected function setUp():void {if(!getenv('LABOR502_PG_MANIFEST'))$this->markTestSkipped('Requires owned disposable cluster.');parent::setUp();\Tests\Support\Da01aPostgresEnvironment::verify(DB::connection()->getPdo());$this->artisan('migrate:fresh',['--force'=>true])->assertExitCode(0);$this->f=$this->offlineFixture();$this->at509('08:00');}
 protected function tearDown():void {foreach($this->workers as $p)if($p->isRunning())$p->stop(0);parent::tearDown();}
 private function worker(array $extra=[]):Process {
  $f=$this->f;$name='offline_'.bin2hex(random_bytes(5));$d=$extra+['operation'=>'sync','org'=>$f['e']->organization_id,'employment'=>$f['period']->id,'actor'=>$this->responsible->id,'organizations'=>[$this->employerA->id,$this->employerB->id],'name'=>$name,'at'=>'2026-12-01T14:00:00Z','terminal'=>$f['terminal']['id']];$p=new Process([PHP_BINARY,base_path('tests/Support/offline-pg-worker.php'),json_encode($d)],base_path(),null,null,50);$this->workers[]=$p;$p->start();$end=microtime(true)+20;
  do{DB::select('SELECT pg_stat_clear_snapshot()');if(DB::selectOne("SELECT count(*) n FROM pg_stat_activity WHERE application_name=? AND wait_event_type='Lock'",[$name])->n>0){$this->assertTrue($p->isRunning());return $p;}if(!$p->isRunning())$this->fail($p->getErrorOutput().$p->getOutput());usleep(20000);}while(microtime(true)<$end);$this->fail('Worker did not reach the employment lock.');
 }
 private function workerResult(Process $p):array {$p->wait();$this->assertSame(0,$p->getExitCode(),$p->getErrorOutput());return json_decode($p->getOutput(),true,flags:JSON_THROW_ON_ERROR);}
 private function hold():void {DB::beginTransaction();DB::table('employments')->where('id',$this->f['period']->id)->lockForUpdate()->first();}


 private function syncData(array $items):array{$p=$this->f['package'];return ['authorization_uuid'=>$p['package']['authorization_uuid'],'digest'=>$p['digest'],'signature'=>$p['signature'],'items'=>$items];}
 private function holdAuthorization():void{DB::beginTransaction();DB::table('labor_offline_authorizations')->where('authorization_uuid',$this->f['package']['package']['authorization_uuid'])->lockForUpdate()->first();}
 public function test_two_sync_processes_keep_one_original_and_identical_receipt():void{$d=['data'=>$this->syncData([$this->offlineItem($this->f,'entry','08:00')])];$this->holdAuthorization();try{$a=$this->worker($d);$b=$this->worker($d);}finally{DB::commit();}$ra=$this->workerResult($a);$this->assertSame($ra,$this->workerResult($b));$this->assertSame('pending_review',$ra['result']['items'][0]['status']);$this->assertDatabaseCount('labor_offline_declarations',1);}
 public function test_sequence_collision_between_processes_preserves_both_outcomes():void{$this->holdAuthorization();try{$a=$this->worker(['data'=>$this->syncData([$this->offlineItem($this->f,'entry','08:00')])]);$b=$this->worker(['data'=>$this->syncData([$this->offlineItem($this->f,'exit','08:00')])]);}finally{DB::commit();}$statuses=[$this->workerResult($a)['result']['items'][0]['status'],$this->workerResult($b)['result']['items'][0]['status']];sort($statuses);$this->assertSame(['conflict','pending_review'],$statuses);$this->assertDatabaseCount('labor_offline_declarations',1);$this->assertDatabaseCount('labor_offline_conflicts',1);}
 private function batch():array{return ['batch_uuid'=>(string)\Illuminate\Support\Str::uuid(),'kind'=>'entry','reason'=>'Entrada colectiva concurrente ficticia','items'=>[['employment_id'=>$this->f['period']->id,'command_uuid'=>(string)\Illuminate\Support\Str::uuid()]]];}
 public function test_two_collective_processes_recover_same_batch_without_duplicates():void{$d=['operation'=>'collective','data'=>$this->batch()];$this->hold();try{$a=$this->worker($d);$b=$this->worker($d);}finally{DB::commit();}$ra=$this->workerResult($a);$this->assertSame($ra,$this->workerResult($b));$this->assertSame('applied',$ra['result']['items'][0]['status']);$this->assertDatabaseCount('labor_attendance_commands',1);$this->assertDatabaseCount('labor_capture_batches',1);}
 public function test_individual_and_collective_entry_serialize_without_losing_declaration():void{$f=$this->f;$mark=['context'=>LaborAttendance::context($f['e']->organization_id,$f['e']->id,$f['l']->id),'command_id'=>(string)\Illuminate\Support\Str::uuid(),'employment_id'=>$f['period']->id,'plate'=>$f['plate']->public_id,'plate_assignment_id'=>LaborCenters::publicPlate($f['plate']->public_id)[1]->id,'kind'=>'entry'];$this->hold();try{$a=$this->worker(['operation'=>'collective','data'=>$this->batch()]);$b=$this->worker(['operation'=>'mark','data'=>$mark,'secret'=>$f['credential']['secret']]);}finally{DB::commit();}$this->assertSame(200,$this->workerResult($a)['status']);$this->assertSame(200,$this->workerResult($b)['status']);$this->assertSame(1,DB::table('labor_attendance_commands')->where('result','applied')->count());$this->assertSame(1,DB::table('labor_attendance_commands')->where('result','pending_review')->count());}
 public function test_revocation_before_sync_lock_release_requires_recovery():void{$this->holdAuthorization();try{$a=$this->worker(['data'=>$this->syncData([$this->offlineItem($this->f,'entry','08:00')])]);DB::table('labor_authorities')->where('user_id',$this->responsible->id)->where('capability','terminal.offline.prepare')->update(['revoked_at'=>now(),'revoked_by'=>$this->dual->id]);}finally{DB::commit();}$this->assertSame('recovery_required',$this->workerResult($a)['result']['items'][0]['status']);$this->assertDatabaseCount('labor_offline_declarations',0);}
}
