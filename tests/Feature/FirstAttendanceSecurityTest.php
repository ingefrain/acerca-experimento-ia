<?php
namespace Tests\Feature;
use App\Attendance\{LaborControl,LaborAuthorities,LaborPrivacy,LaborBinding,LaborCenters,LaborAttendance,EmployeeAccess,LaborPolicy};
use App\Identity\EmployeeInvitations;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concerns\CreatesFirstAttendance;
use Tests\TestCase;
class FirstAttendanceSecurityTest extends TestCase {
 use RefreshDatabase,CreatesFirstAttendance;
 private function denied(callable $f,int $code):void{try{$f();$this->fail('Expected denial');}catch(\Symfony\Component\HttpKernel\Exception\HttpException $x){$this->assertSame($code,$x->getStatusCode());}}
 private function data(array $f,string $kind='entry'):array{return ['context'=>LaborAttendance::context($f['e']->organization_id,$f['e']->id,$f['l']->id),'command_id'=>(string)Str::uuid(),'employment_id'=>$f['period']->id,'plate'=>$f['plate']->public_id,'plate_assignment_id'=>LaborCenters::publicPlate($f['plate']->public_id)[1]->id,'kind'=>$kind];}
 public function test_verified_initial_authority_can_start_502_without_legacy_grants():void {
  $this->laborFixtures();config(['attendance.privacy_enabled'=>true]);
  DB::table('employee_access_managers')->where('organization_id',$this->employerA->id)->update(['revoked_at'=>now()]);
  DB::table('labor_onboarding_operators')->insert(['organization_id'=>$this->employerA->id,'user_id'=>$this->dual->id,'expires_at'=>now()->addDay()]);
  $ids=[];foreach([...LaborPolicy::CAPABILITIES,'access.manage'] as $cap)$ids[$cap]=app(LaborAuthorities::class)->grant($this->dual,$this->employerA->id,['user_id'=>$this->responsible->id,'capability'=>$cap,'expires_at'=>now()->addHours(3)->toIso8601String(),'verified_reference'=>'Representación ficticia comprobada']);
  $p=$this->patron();[$e,$u,$l]=$this->linkPerson();$this->periodFor($e,$p);
  $this->cmd('own.accept',['revision'=>$l->revision,'current_password'=>'IdentityPassword2026'],$l->id,actor:$u);
  $this->assertSame($e->id,LaborControl::own($u,$this->employerA->id)[3]->id);
  $this->assertFalse(app(LaborPolicy::class)->allows($this->dual,$this->employerA,'employee.view'));
  app(LaborAuthorities::class)->revoke($this->dual,$this->employerA->id,$ids['employee.create']);
  $this->denied(fn()=>$this->person(),403);
 }
 public function test_assisted_delivery_never_creates_personal_receipt_and_rejects_account_holder():void {
  $f=$this->flowFixtures();extract($f);$s=app(LaborPrivacy::class);
  $s->save($this->responsible,$e->organization_id,$employer->id,['revision'=>0,'title'=>'Aviso ficticio','text'=>'Texto de laboratorio','effective_at'=>now()->toIso8601String()]);
  $v=$s->publish($this->responsible,$e->organization_id,$employer->id,1);
  $without=$this->person();$this->periodFor($without,$employer);
  $s->assisted($this->responsible,$e->organization_id,$without->id,$v->id,'Entrega ficticia comprobada');
  $this->assertDatabaseCount('labor_privacy_receipts',0);
  $this->assertSame(1,DB::table('labor_control_events')->where('action','privacy.assisted_delivery')->count());
  $this->denied(fn()=>$s->assisted($this->responsible,$e->organization_id,$e->id,$v->id,'Intento asistido incorrecto'),409);
 }
 public function test_expiry_attempt_limit_and_revoked_approval():void {
  extract($this->flowFixtures());$s=app(LaborBinding::class);$org=$e->organization_id;
  $s->configure($this->responsible,$org,['mode'=>'numeric','request_minutes'=>5,'attempts'=>3,'browser_limit'=>2,'credential_days'=>90,'revision'=>0]);
  $r=$s->request($u,$org,['employment_id'=>$period->id,'browser_label'=>'Ficticio','confirm'=>true]);
  for($i=0;$i<3;$i++)$this->denied(fn()=>$s->decide($this->responsible,$org,$r['request_id'],true,'0000'),422);
  $this->denied(fn()=>$s->decide($this->responsible,$org,$r['request_id'],true,$r['number']),409);
  $r=$s->request($u,$org,['employment_id'=>$period->id,'browser_label'=>'Vencido','confirm'=>true]);
  $this->travel(6)->minutes();
  $this->denied(fn()=>$s->decide($this->responsible,$org,$r['request_id'],true,$r['number']),409);$this->travelBack();
  $r=$s->request($u,$org,['employment_id'=>$period->id,'browser_label'=>'Autorización revocada','confirm'=>true]);
  $s->decide($this->responsible,$org,$r['request_id'],true,$r['number']);
  app(LaborAuthorities::class)->revoke($this->dual,$org,$authorities['binding.manage']);
  $this->denied(fn()=>$s->consume($u,$org,$r['request_id'],$r['nonce']),403);
  DB::table('labor_browser_credentials')->where('id',$credential['id'])->update(['issued_at'=>now()->subDays(91),'expires_at'=>now()->subDay()]);
  $this->denied(fn()=>DB::transaction(fn()=>$s->authenticate($org,$credential['secret'])),403);
 }
 public function test_date_and_center_never_automatically_change_state_but_explicit_authorized_events_do():void {
  $f=$this->flowFixtures();extract($f);$s=app(LaborAttendance::class);$org=$e->organization_id;
  $a=$s->mark($org,$credential['secret'],$this->data($f));$this->travel(1)->days();
  $this->assertSame($a->id,DB::table('labor_attendance_streams')->first()->open_command_id);
  $x=$s->mark($org,$credential['secret'],$this->data($f,'exit'));$this->assertSame('exit_closed',$x->reason);$this->assertSame('applied',$x->result);$this->travelBack();
  $this->assertNull(DB::table('labor_attendance_streams')->first()->open_command_id);
  $a=$s->mark($org,$credential['secret'],$this->data($f));
  $centers=app(LaborCenters::class);$c2=$centers->create($this->responsible,$org,['employer_entity_id'=>$employer->id,'kind'=>'work','name'=>'Obra sur ficticia']);
  $p2=$centers->point($this->responsible,$org,$c2,'Puerta');$plate2=$centers->plate($this->responsible,$org,$p2);
  $d=$this->data($f,'break_start');$d['plate']=$plate2->public_id;$d['plate_assignment_id']=LaborCenters::publicPlate($plate2->public_id)[1]->id;
  $this->denied(fn()=>$s->mark($org,$credential['secret'],$d),403);
  $this->assertSame($a->id,DB::table('labor_attendance_streams')->first()->open_command_id);
  $centers->policy($this->responsible,$org,$period->id,'any_active');
  $x=$s->mark($org,$credential['secret'],$d);$this->assertSame('break_started',$x->reason);$this->assertSame('applied',$x->result);
  $this->assertSame($a->id,DB::table('labor_attendance_streams')->first()->open_command_id);
  $this->assertSame($center,DB::table('labor_attendance_streams')->first()->center_id);
  $this->assertSame($c2,$x->center_id);
 }
 public function test_one_account_two_organizations_and_revocation_does_not_cross():void {
  $f=$this->flowFixtures();extract($f);$orgB=$this->employerB->id;
  [, $token]=$this->invitation($this->employerB);
  app(EmployeeInvitations::class)->consume($token,$u,['current_password'=>'IdentityPassword2026']);
  $i=DB::table('employee_access_identifiers')->where('organization_id',$orgB)->where('user_id',$u->id)->first();
  $e2=$this->person($i->id,$orgB);$patron2=$this->patron('Patronal B ficticia',$orgB);$period2=$this->periodFor($e2,$patron2);
  $g=DB::table('employee_access_grants')->where('organization_id',$orgB)->where('user_id',$u->id)->first();
  $r=$this->cmd('account.propose',['revision'=>$e2->revision,'identifier_revision'=>$i->revision,'grant_revision'=>$g->revision,'verification_method'=>'in_person'],$e2->id,$orgB);
  $l2=DB::table('employee_account_links')->find($r[0]['subject']);
  $this->cmd('own.accept',['revision'=>$l2->revision,'current_password'=>'IdentityPassword2026'],$l2->id,$orgB,$u);
  DB::table('labor_binding_policies')->insert(['organization_id'=>$orgB,'mode'=>'automatic']);
  $s=app(LaborBinding::class);$r=$s->request($u,$orgB,['employment_id'=>$period2->id,'browser_label'=>'Mismo navegador B','confirm'=>true]);$c2=$s->consume($u,$orgB,$r['request_id'],$r['nonce']);
  $s->revoke($u,$e->organization_id,$credential['id']);
  $this->assertSame($e2->id,DB::transaction(fn()=>$s->authenticate($orgB,$c2['secret']))[3]->id);
  $this->denied(fn()=>DB::transaction(fn()=>$s->authenticate($orgB,$credential['secret'])),403);
  $this->assertNotSame(\App\Http\Controllers\LaborBindingController::cookie($orgB),\App\Http\Controllers\LaborBindingController::cookie($e->organization_id));
 }
 public function test_resident_without_administration_gets_scoped_login_destination():void {
  extract($this->flowFixtures());
  $resident=User::factory()->create(['username'=>'residente.ficticio','auth_identity_mode'=>'personal','password'=>'FictitiousPassword2026','activation_pending'=>false]);
  app(LaborAuthorities::class)->grant($this->responsible,$e->organization_id,['user_id'=>$resident->id,'capability'=>'binding.manage','parent_id'=>$authorities['binding.manage'],'employer_entity_id'=>$employer->id,'center_id'=>$center,'employee_id'=>$e->id,'expires_at'=>now()->addHours(2)->toIso8601String(),'verified_reference'=>'Residente ficticio limitado']);
  auth()->logout();
  $this->post('/login',['mode'=>'username','username'=>'residente.ficticio','password'=>'FictitiousPassword2026'])->assertRedirect(route('labor.flow.hub'));
  $this->assertFalse(app(EmployeeAccess::class)->hasAdministration($resident));
  $this->get(route('labor.flow.binding.queue',$e->organization_id,false))->assertOk();
  $this->get(route('labor.flow.binding.queue',$this->employerB->id,false))->assertForbidden();
 }
 public function test_new_grant_acceptance_cycle_does_not_revive_old_link():void {
  extract($this->flowFixtures());
  DB::table('employee_access_grants')->where('id',$l->grant_id)->update(['revision'=>20,'accepted_revision'=>20]);
  $this->denied(fn()=>DB::transaction(fn()=>app(LaborBinding::class)->authenticate($e->organization_id,$credential['secret'])),403);
  $this->assertSame('accepted',DB::table('employee_account_links')->find($l->id)->status);
 }
}
