<?php
namespace Tests\Feature;
use App\Attendance\{LaborAttendance,LaborBinding,LaborCenters};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concerns\CreatesFirstAttendance;
use Tests\TestCase;
class LaborAttendance506Test extends TestCase {
 use RefreshDatabase,CreatesFirstAttendance;
 private function data(array $f,string $kind='entry'):array{return ['context'=>LaborAttendance::context($f['e']->organization_id,$f['e']->id,$f['l']->id),'command_id'=>(string)Str::uuid(),'employment_id'=>$f['period']->id,'plate'=>$f['plate']->public_id,'plate_assignment_id'=>LaborCenters::publicPlate($f['plate']->public_id)[1]->id,'kind'=>$kind,'declared_at'=>now()->toIso8601String()];}
 private function denied(callable $f,int $code):void{try{$f();$this->fail('Expected denial');}catch(\Symfony\Component\HttpKernel\Exception\HttpException $x){$this->assertSame($code,$x->getStatusCode());}}
 public function test_entry_exit_and_retries_survive_rotation_without_duplicate_or_notice_gate():void {
  $f=$this->flowFixtures();extract($f);$s=app(LaborAttendance::class);$d=$this->data($f);
  $a=$s->mark($e->organization_id,$credential['secret'],$d);$this->assertSame('applied',$a->result);
  $this->assertSame($a->id,$s->mark($e->organization_id,$credential['secret'],$d)->id);
  $this->denied(fn()=>$s->mark($e->organization_id,$credential['secret'],array_replace($d,['kind'=>'exit'])),409);
  $binding=app(LaborBinding::class);$r=$binding->request($u,$e->organization_id,['employment_id'=>$period->id,'browser_label'=>'Reemplazo','confirm'=>true,'replace_credential_id'=>$credential['id']]);$binding->decide($this->responsible,$e->organization_id,$r['request_id'],true);$c2=$binding->consume($u,$e->organization_id,$r['request_id'],$r['nonce']);
  $this->assertSame($a->id,$s->mark($e->organization_id,$c2['secret'],$d)->id);
  $exit=$s->mark($e->organization_id,$c2['secret'],$this->data($f,'exit'));$this->assertSame('applied',$exit->result);
  $this->assertNull(DB::table('labor_attendance_streams')->first()->open_command_id);
  $this->assertDatabaseCount('labor_attendance_commands',2);$this->assertDatabaseCount('labor_privacy_receipts',0);
  $this->denied(fn()=>$s->mark($e->organization_id,$credential['secret'],$d),403);
 }
 public function test_pending_declarations_preserve_operational_state_and_originals():void {
  $f=$this->flowFixtures();extract($f);$s=app(LaborAttendance::class);
  $x=$s->mark($e->organization_id,$credential['secret'],$this->data($f,'exit'));$this->assertSame('exit_without_entry',$x->reason);
  $a=$s->mark($e->organization_id,$credential['secret'],$this->data($f));$this->assertSame('applied',$a->result);
  $b=$s->mark($e->organization_id,$credential['secret'],$this->data($f));$this->assertSame('pending_review',$b->result);
  $this->assertSame($a->id,DB::table('labor_attendance_streams')->first()->open_command_id);
  $this->assertDatabaseCount('labor_attendance_commands',3);
  $this->expectException(\Illuminate\Database\QueryException::class);DB::table('labor_attendance_commands')->where('id',$a->id)->delete();
 }
 public function test_reassignment_closed_center_and_end_period_deny_without_labor_absence():void {
  $f=$this->flowFixtures();extract($f);$s=app(LaborAttendance::class);$d=$this->data($f);$centers=app(LaborCenters::class);
  $p2=$centers->point($this->responsible,$e->organization_id,$center,'Acceso reubicado');
  $centers->plate($this->responsible,$e->organization_id,$p2,$plate->id);
  $this->denied(fn()=>$s->mark($e->organization_id,$credential['secret'],$d),409);
  $centers->close($this->responsible,$e->organization_id,$center);
  $this->denied(fn()=>$s->mark($e->organization_id,$credential['secret'],$this->data($f)),403);
  $this->assertDatabaseCount('labor_attendance_commands',0);$this->assertDatabaseCount('labor_attendance_rejections',2);
 }
 public function test_multiple_periods_require_explicit_selection_and_do_not_fan_out():void {
  $f=$this->flowFixtures();extract($f);$other=$this->patron('Segunda patronal ficticia');$p2=$this->periodFor($e,$other,'2025-01-01','Dos relaciones autorizadas');
  $s=app(LaborAttendance::class);$d=$this->data($f);
  $s->mark($e->organization_id,$credential['secret'],$d);
  $this->assertDatabaseCount('labor_attendance_commands',1);
  $this->denied(fn()=>$s->mark($e->organization_id,$credential['secret'],array_replace($d,['command_id'=>(string)Str::uuid(),'employment_id'=>$p2->id])),403);
  $this->assertDatabaseCount('labor_attendance_streams',1);
 }
}
