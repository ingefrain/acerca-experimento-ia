<?php
namespace Tests\Postgres;
use App\Attendance\{LaborAttendance,LaborBinding,LaborCenters,LaborPrivacy};
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\Concerns\CreatesFirstAttendance;
use Tests\Support\Da01aPostgresEnvironment;
use Tests\TestCase;
class FirstAttendancePostgresTest extends TestCase {
 use CreatesFirstAttendance;
 private array $workers=[];private array $f;
 protected function setUp():void {
  if(!getenv('LABOR502_PG_MANIFEST')||!getenv('ACERCA_FLOW506_TEST'))$this->markTestSkipped('Requires isolated integrated PostgreSQL runner.');
  parent::setUp();Da01aPostgresEnvironment::verify(DB::connection()->getPdo());
  $this->artisan('migrate:fresh',['--force'=>true])->assertExitCode(0);$this->f=$this->flowFixtures();
 }
 protected function tearDown():void {foreach($this->workers as $p)if($p->isRunning())$p->stop(0);parent::tearDown();}
 private function data():array {
  $f=$this->f;return ['context'=>LaborAttendance::context($f['e']->organization_id,$f['e']->id,$f['l']->id),'command_id'=>(string)Str::uuid(),'employment_id'=>$f['period']->id,'plate'=>$f['plate']->public_id,'plate_assignment_id'=>LaborCenters::publicPlate($f['plate']->public_id)[1]->id,'kind'=>'entry','declared_at'=>now()->toIso8601String()];
 }
 private function hold(string $table,int $id):void {DB::beginTransaction();DB::table($table)->where('id',$id)->lockForUpdate()->first();}
 private function worker(array $extra,bool $waiting=true):Process {
  $f=$this->f;$name='flow506_'.bin2hex(random_bytes(5));$input=$extra+['operation'=>'mark','data'=>$this->data(),'secret'=>$f['credential']['secret'],'actor'=>$f['u']->id,'organization'=>$f['e']->organization_id,'organizations'=>[$this->employerA->id,$this->employerB->id],'name'=>$name];
  $p=new Process([PHP_BINARY,base_path('tests/Support/first-attendance-pg-worker.php'),json_encode($input)],base_path(),null,null,50);$this->workers[]=$p;$p->start();
  if(!$waiting)return $p;$end=microtime(true)+20;
  do{DB::select('SELECT pg_stat_clear_snapshot()');if(DB::selectOne("SELECT count(*) n FROM pg_stat_activity WHERE application_name=? AND wait_event_type='Lock'",[$name])->n>0){$this->assertTrue($p->isRunning());return $p;}if(!$p->isRunning())$this->fail($p->getOutput().$p->getErrorOutput());usleep(20000);}while(microtime(true)<$end);
  $this->fail('Independent worker did not reach expected database lock.');
 }
 private function results(Process ...$ps):array {
  $out=[];foreach($ps as $p){$p->wait();$this->assertSame(0,$p->getExitCode(),$p->getErrorOutput().$p->getOutput());$out[]=json_decode($p->getOutput(),true,flags:JSON_THROW_ON_ERROR)['status'];}sort($out);return $out;
 }
 public function test_concurrent_same_uuid_creates_one_original_and_receipt():void {
  $d=$this->data();$this->hold('users',$this->f['u']->id);
  try{$a=$this->worker(['data'=>$d]);$b=$this->worker(['data'=>$d]);}finally{DB::commit();}
  $this->assertSame([200,200],$this->results($a,$b));$this->assertDatabaseCount('labor_attendance_commands',1);$this->assertSame(1,DB::table('labor_attendance_streams')->first()->revision);
 }
 public function test_two_distinct_entries_preserve_one_open_and_one_review():void {
  $this->hold('users',$this->f['u']->id);
  try{$a=$this->worker([]);$b=$this->worker([]);}finally{DB::commit();}
  $this->assertSame([200,200],$this->results($a,$b));$this->assertSame(['applied','pending_review'],DB::table('labor_attendance_commands')->orderBy('result')->pluck('result')->all());
  $this->assertSame(1,DB::table('labor_attendance_streams')->first()->revision);
 }
 public function test_revocation_wins_over_waiting_mark():void {
  $f=$this->f;$this->hold('users',$f['u']->id);
  try{$a=$this->worker([]);app(LaborBinding::class)->revoke($f['u'],$f['e']->organization_id,$f['credential']['id']);}finally{DB::commit();}
  $this->assertSame([403],$this->results($a));$this->assertDatabaseCount('labor_attendance_commands',0);
 }
 public function test_period_end_wins_over_waiting_mark():void {
  $f=$this->f;$this->hold('employments',$f['period']->id);
  try{$a=$this->worker([]);$this->cmd('employment.end',['revision'=>1,'ends_on'=>now()->subDay()->toDateString(),'end_reason_code'=>'period_end'],$f['period']->id);}finally{DB::commit();}
  $this->assertSame([403],$this->results($a));$this->assertDatabaseCount('labor_attendance_commands',0);
 }
 public function test_plate_reassignment_wins_over_presented_context():void {
  $f=$this->f;$s=app(LaborCenters::class);$point=$s->point($this->responsible,$f['e']->organization_id,$f['center'],'Punto nuevo');
  $this->hold('labor_centers',$f['center']);
  try{$a=$this->worker([]);$s->plate($this->responsible,$f['e']->organization_id,$point,$f['plate']->id);}finally{DB::commit();}
  $this->assertSame([409],$this->results($a));$this->assertDatabaseCount('labor_attendance_commands',0);
 }
 public function test_ordinary_mark_does_not_lock_organization():void {
  DB::beginTransaction();DB::table('organizations')->where('id',$this->employerA->id)->lock('FOR NO KEY UPDATE')->first();
  try{$a=$this->worker([],false);$this->assertSame([200],$this->results($a));}finally{DB::commit();}
 }
 public function test_concurrent_consumption_never_issues_two_secrets():void {
  $f=$this->f;$s=app(LaborBinding::class);$r=$s->request($f['u'],$f['e']->organization_id,['employment_id'=>$f['period']->id,'browser_label'=>'Concurrente','confirm'=>true]);$s->decide($this->responsible,$f['e']->organization_id,$r['request_id'],true);
  $this->hold('users',$f['u']->id);
  try{$a=$this->worker(['operation'=>'consume','request'=>$r['request_id'],'nonce'=>$r['nonce']]);$b=$this->worker(['operation'=>'consume','request'=>$r['request_id'],'nonce'=>$r['nonce']]);}finally{DB::commit();}
  $this->assertSame([200,409],$this->results($a,$b));$this->assertDatabaseCount('labor_browser_credentials',2);
 }
 public function test_concurrent_receipt_has_exactly_one_association_version():void {
  $f=$this->f;$s=app(LaborPrivacy::class);$s->save($this->responsible,$f['e']->organization_id,$f['employer']->id,['revision'=>0,'title'=>'Aviso ficticio','text'=>'Prueba de recibo','effective_at'=>now()->toIso8601String()]);$v=$s->publish($this->responsible,$f['e']->organization_id,$f['employer']->id,1);
  $this->hold('users',$f['u']->id);
  try{$a=$this->worker(['operation'=>'receive','notice'=>$v->id,'hash'=>$v->content_hash]);$b=$this->worker(['operation'=>'receive','notice'=>$v->id,'hash'=>$v->content_hash]);}finally{DB::commit();}
  $this->assertSame([200,200],$this->results($a,$b));$this->assertDatabaseCount('labor_privacy_receipts',1);
 }
 public function test_center_closure_wins_over_waiting_mark():void {
  $f=$this->f;$this->hold('labor_centers',$f['center']);
  try{$a=$this->worker([]);app(LaborCenters::class)->close($this->responsible,$f['e']->organization_id,$f['center']);}finally{DB::commit();}
  $this->assertSame([403],$this->results($a));$this->assertDatabaseCount('labor_attendance_commands',0);
 }
 public function test_link_revocation_wins_over_waiting_mark():void {
  $f=$this->f;$this->hold('employee_account_links',$f['l']->id);
  try{$a=$this->worker([]);$this->cmd('account.revoke',['revision'=>2,'close_reason'=>'manager_revoked'],$f['l']->id);}finally{DB::commit();}
  $this->assertSame([403],$this->results($a));$this->assertDatabaseCount('labor_attendance_commands',0);
 }

 public function test_two_break_starts_preserve_one_active_break_and_one_declaration():void {
  $f=$this->f;app(LaborAttendance::class)->mark($f['e']->organization_id,$f['credential']['secret'],$this->data());
  $this->hold('users',$f['u']->id);
  try{$a=$this->worker(['data'=>array_replace($this->data(),['kind'=>'break_start'])]);$b=$this->worker(['data'=>array_replace($this->data(),['kind'=>'break_start'])]);}finally{DB::commit();}
  $this->assertSame([200,200],$this->results($a,$b));$this->assertSame(['applied','pending_review'],DB::table('labor_attendance_commands')->where('kind','break_start')->orderBy('result')->pluck('result')->all());
  $s=DB::table('labor_attendance_streams')->first();$this->assertSame(2,$s->revision);$this->assertNotNull($s->break_command_id);
 }
 public function test_same_break_uuid_is_idempotent_under_concurrency():void {
  $f=$this->f;app(LaborAttendance::class)->mark($f['e']->organization_id,$f['credential']['secret'],$this->data());
  $d=array_replace($this->data(),['kind'=>'break_start']);$this->hold('users',$f['u']->id);
  try{$a=$this->worker(['data'=>$d]);$b=$this->worker(['data'=>$d]);}finally{DB::commit();}
  $this->assertSame([200,200],$this->results($a,$b));$this->assertDatabaseCount('labor_attendance_commands',2);$this->assertSame(2,DB::table('labor_attendance_streams')->first()->revision);
 }
 public function test_two_break_ends_apply_only_one_return():void {
  $f=$this->f;$s=app(LaborAttendance::class);$s->mark($f['e']->organization_id,$f['credential']['secret'],$this->data());$s->mark($f['e']->organization_id,$f['credential']['secret'],array_replace($this->data(),['kind'=>'break_start']));
  $this->hold('users',$f['u']->id);
  try{$a=$this->worker(['data'=>array_replace($this->data(),['kind'=>'break_end'])]);$b=$this->worker(['data'=>array_replace($this->data(),['kind'=>'break_end'])]);}finally{DB::commit();}
  $this->assertSame([200,200],$this->results($a,$b));$stream=DB::table('labor_attendance_streams')->first();$this->assertSame(3,$stream->revision);$this->assertNull($stream->break_command_id);$this->assertNotNull($stream->open_command_id);
  $this->assertSame(1,DB::table('labor_attendance_commands')->where('kind','break_end')->where('result','pending_review')->count());
 }
 public function test_racing_exit_and_break_never_both_apply():void {
  $f=$this->f;app(LaborAttendance::class)->mark($f['e']->organization_id,$f['credential']['secret'],$this->data());$this->hold('users',$f['u']->id);
  try{$a=$this->worker(['data'=>array_replace($this->data(),['kind'=>'break_start'])]);$b=$this->worker(['data'=>array_replace($this->data(),['kind'=>'exit'])]);}finally{DB::commit();}
  $this->assertSame([200,200],$this->results($a,$b));$events=DB::table('labor_attendance_commands')->where('kind','!=','entry')->get();
  $this->assertSame(1,$events->where('result','applied')->count());$this->assertSame(1,$events->where('result','pending_review')->count());
  $stream=DB::table('labor_attendance_streams')->first();$this->assertSame(2,$stream->revision);
  $this->assertSame($events->firstWhere('result','applied')->kind==='break_start',!is_null($stream->break_command_id));
 }
 public function test_revocation_wins_over_waiting_break():void {
  $f=$this->f;app(LaborAttendance::class)->mark($f['e']->organization_id,$f['credential']['secret'],$this->data());$this->hold('users',$f['u']->id);
  try{$a=$this->worker(['data'=>array_replace($this->data(),['kind'=>'break_start'])]);app(LaborBinding::class)->revoke($f['u'],$f['e']->organization_id,$f['credential']['id']);}finally{DB::commit();}
  $this->assertSame([403],$this->results($a));$this->assertDatabaseCount('labor_attendance_commands',1);$this->assertNull(DB::table('labor_attendance_streams')->first()->break_command_id);
 }
 public function test_same_uuid_different_kinds_conflict_without_second_original():void {
  $f=$this->f;app(LaborAttendance::class)->mark($f['e']->organization_id,$f['credential']['secret'],$this->data());$d=array_replace($this->data(),['kind'=>'break_start']);$this->hold('users',$f['u']->id);
  try{$a=$this->worker(['data'=>$d]);$b=$this->worker(['data'=>array_replace($d,['kind'=>'exit'])]);}finally{DB::commit();}
  $this->assertSame([200,409],$this->results($a,$b));$this->assertDatabaseCount('labor_attendance_commands',2);$this->assertSame(2,DB::table('labor_attendance_streams')->first()->revision);
 }
}
