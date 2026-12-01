<?php
namespace Tests\Feature;
use App\Attendance\{LaborAttendance,LaborAttendanceState,LaborBinding,LaborCenters};
use App\Http\Controllers\LaborBindingController;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concerns\CreatesFirstAttendance;
use Tests\TestCase;

class LaborBreaks506Test extends TestCase {
 use RefreshDatabase,CreatesFirstAttendance;
 private function data(array $f,string $kind):array{return ['context'=>LaborAttendance::context($f['e']->organization_id,$f['e']->id,$f['l']->id),'command_id'=>(string)Str::uuid(),'employment_id'=>$f['period']->id,'plate'=>$f['plate']->public_id,'plate_assignment_id'=>LaborCenters::publicPlate($f['plate']->public_id)[1]->id,'kind'=>$kind,'declared_at'=>now()->toIso8601String()];}
 private function mark(array $f,string $kind):object{return app(LaborAttendance::class)->mark($f['e']->organization_id,$f['credential']['secret'],$this->data($f,$kind));}
 private function stream():object{return DB::table('labor_attendance_streams')->first();}
 private function viewState(array $f,string $state,array $actions):void{
  $r=$this->withCookie(LaborBindingController::cookie($f['e']->organization_id),$f['credential']['secret'])->get(route('labor.flow.mark.show',[$f['e']->organization_id,$f['plate']->public_id],false))->assertOk()->assertSee('data-attendance-state="'.$state.'"',false);
  foreach(LaborAttendanceState::LABELS as $kind=>$label){
   if(in_array($kind,$actions,true))$r->assertSee('name="kind" value="'.$kind.'"',false)->assertSee($label);
   else $r->assertDontSee('name="kind" value="'.$kind.'"',false);
  }
  $r->assertDontSee('<select name="employment_id"',false);
  if(count($actions)===2)$r->assertSee('data-action-count="2"',false)->assertSee('attendance-actions');
 }
 public function test_complete_cycle_multiple_breaks_and_server_rendered_actions():void{
  $f=$this->flowFixtures();$this->withCredentials();auth()->logout();
  $this->viewState($f,'idle',['entry']);
  $entry=$this->mark($f,'entry');$this->viewState($f,'open',['break_start','exit']);
  $break=$this->mark($f,'break_start');$this->viewState($f,'break',['break_end']);
  $this->assertSame($entry->id,$this->stream()->open_command_id);$this->assertSame($break->id,$this->stream()->break_command_id);
  $this->mark($f,'break_end');$this->viewState($f,'open',['break_start','exit']);
  $this->mark($f,'break_start');$this->mark($f,'break_end');$this->mark($f,'exit');$this->viewState($f,'idle',['entry']);
  $this->assertSame(6,$this->stream()->revision);$this->assertNull($this->stream()->break_command_id);
  $this->assertSame(['entry','break_start','break_end','break_start','break_end','exit'],DB::table('labor_attendance_commands')->orderBy('id')->pluck('kind')->all());
  $this->assertSame(6,DB::table('labor_attendance_commands')->where('result','applied')->count());
 }
 public function test_authenticated_incompatible_declarations_never_change_valid_state():void{
  $f=$this->flowFixtures();
  foreach(['exit','break_start','break_end'] as $kind)$this->assertSame('pending_review',$this->mark($f,$kind)->result);
  $this->assertSame(0,$this->stream()->revision);
  $entry=$this->mark($f,'entry');
  foreach(['entry','break_end'] as $kind)$this->assertSame('pending_review',$this->mark($f,$kind)->result);
  $break=$this->mark($f,'break_start');
  foreach(['entry','break_start','exit'] as $kind)$this->assertSame('pending_review',$this->mark($f,$kind)->result);
  $this->assertSame(2,$this->stream()->revision);$this->assertSame($entry->id,$this->stream()->open_command_id);$this->assertSame($break->id,$this->stream()->break_command_id);
  $this->assertSame(8,DB::table('labor_attendance_commands')->where('result','pending_review')->count());
  $this->expectException(\Illuminate\Database\QueryException::class);DB::table('labor_attendance_commands')->where('id',$break->id)->update(['reason'=>'changed']);
 }
 public function test_night_shift_and_authorized_center_transfer_do_not_close_or_reset_state():void{
  $this->travelTo(\Carbon\Carbon::parse('2026-11-29 23:50:00','America/Mexico_City'));
  $f=$this->flowFixtures();$entry=$this->mark($f,'entry');
  $this->travelTo(\Carbon\Carbon::parse('2026-11-30 00:05:00','America/Mexico_City'));$this->mark($f,'break_start');
  $centers=app(LaborCenters::class);$org=$f['e']->organization_id;
  $other=$centers->create($this->responsible,$org,['employer_entity_id'=>$f['employer']->id,'kind'=>'work','name'=>'Obra Sur ficticia']);
  $point=$centers->point($this->responsible,$org,$other,'Acceso sur');$plate=$centers->plate($this->responsible,$org,$point);
  $centers->assign($this->responsible,$org,$f['period']->id,$other,'2025-01-01');
  $f['plate']=$plate;
  $this->viewState($f,'break',['break_end']);
  $this->assertSame($entry->id,$this->stream()->open_command_id);$this->assertSame($f['center'],$this->stream()->center_id);
  $this->assertSame('applied',$this->mark($f,'break_end')->result);
  $this->assertSame('applied',$this->mark($f,'exit')->result);
  $this->assertNull($this->stream()->open_command_id);
  $this->assertSame([$f['center'],$f['center'],$other,$other],DB::table('labor_attendance_commands')->orderBy('id')->pluck('center_id')->all());
 }
 public function test_break_retry_after_lost_response_and_revocation():void{
  $f=$this->flowFixtures();$this->mark($f,'entry');$d=$this->data($f,'break_start');$service=app(LaborAttendance::class);
  $a=$service->mark($f['e']->organization_id,$f['credential']['secret'],$d);$this->mark($f,'break_end');
  $this->assertSame($a->id,$service->mark($f['e']->organization_id,$f['credential']['secret'],$d)->id);
  $this->assertSame(3,$this->stream()->revision);$this->assertDatabaseCount('labor_attendance_commands',3);
  app(LaborBinding::class)->revoke($f['u'],$f['e']->organization_id,$f['credential']['id']);
  try{$service->mark($f['e']->organization_id,$f['credential']['secret'],$d);$this->fail('Revoked credential accepted');}catch(\Symfony\Component\HttpKernel\Exception\HttpException $e){$this->assertSame(403,$e->getStatusCode());}
  $this->assertDatabaseCount('labor_attendance_commands',3);
 }
 public function test_only_relation_authorized_for_this_point_is_selected_and_other_relations_are_denied():void{
  $f=$this->flowFixtures();$org=$f['e']->organization_id;$this->mark($f,'entry');
  $other=$this->patron('Segunda patronal ficticia');$p2=$this->periodFor($f['e'],$other,'2025-01-01','Relación simultánea ficticia');
  $centers=app(LaborCenters::class);$centers->policy($this->responsible,$org,$p2->id,'specific');
  $this->withCookie(LaborBindingController::cookie($org),$f['credential']['secret']);
  $url=route('labor.flow.mark.show',[$org,$f['plate']->public_id],false);
  $this->get($url)->assertOk()->assertSee('Jornada activa')->assertDontSee('<select name="employment_id"',false);
  $this->get($url.'?employment_id='.$p2->id)->assertForbidden();
  $this->get($url.'?employment_id='.$f['period']->id)->assertOk()->assertSee('Jornada activa')->assertSee('value="break_start"',false)->assertSee('value="exit"',false)->assertDontSee('name="kind" value="entry"',false);
  $this->get($url.'?employment_id=999999')->assertForbidden();
 }
}
