<?php
namespace Tests\Feature;
use App\Attendance\{LaborTerminals,LaborAttendance,LaborAuthorities,LaborCenters,LaborGeolocation};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB,Hash};
use Illuminate\Support\Str;
use Tests\Concerns\CreatesTerminals508;
use Tests\TestCase;
class LaborTerminals508Test extends TestCase {
 use RefreshDatabase,CreatesTerminals508;
 private function denied(callable $fn,int $status=403):void {try{$fn();$this->fail('Unauthorized operation accepted');}catch(\Symfony\Component\HttpKernel\Exception\HttpException $ex){$this->assertSame($status,$ex->getStatusCode());}}
 public function test_kiosk_cycle_uses_same_stream_and_lost_response_retries():void {
  $f=$this->terminalFixtures();$ctx=$this->terminalContext($f);$d=$this->terminalData($ctx);$first=$this->terminalMark($f,$d);$this->assertSame('applied',$first->result);$this->assertNull($first->user_id);$this->assertNull($first->link_id);$this->assertNull($first->credential_id);
  $this->travel(3)->minutes();$this->assertSame($first->id,$this->terminalMark($f,$d)->id);
  foreach(['break_start','break_end','break_start','break_end','exit'] as $kind){$this->travel(6)->minutes();$ctx=$this->terminalContext($f);$this->assertContains($kind,$ctx['attendance']['actions']);$this->assertSame('applied',$this->terminalMark($f,$this->terminalData($ctx,$kind))->result);}
  $this->assertNull(DB::table('labor_attendance_streams')->value('open_command_id'));$this->assertDatabaseCount('labor_attendance_commands',6);$this->assertDatabaseCount('labor_terminal_captures',6);
 }
 public function test_used_context_cannot_issue_another_command_or_change_content():void {
  $f=$this->terminalFixtures();$d=$this->terminalData($this->terminalContext($f));$this->terminalMark($f,$d);$new=$d;$new['command_id']=(string)Str::uuid();$this->denied(fn()=>$this->terminalMark($f,$new),409);$d['kind']='exit';$this->denied(fn()=>$this->terminalMark($f,$d),409);$this->assertDatabaseCount('labor_attendance_commands',1);
 }
 public function test_expired_context_and_rotated_pin_are_rejected():void {
  $f=$this->terminalFixtures();$d=$this->terminalData($this->terminalContext($f));$this->travel(121)->seconds();$this->denied(fn()=>$this->terminalMark($f,$d));
  $d=$this->terminalData($this->terminalContext($f));app(LaborTerminals::class)->pin($this->responsible,$f['e']->organization_id,$f['period']->id,'135790');$this->denied(fn()=>$this->terminalMark($f,$d));$this->assertDatabaseCount('labor_attendance_commands',0);
 }
 public function test_pin_brute_force_is_limited_across_terminal_attempts():void {
  $f=$this->terminalFixtures();$org=$f['e']->organization_id;for($i=0;$i<5;$i++)$this->denied(fn()=>app(LaborTerminals::class)->identify($org,$f['terminal']['secret'],['number'=>$f['number'],'pin'=>'999999'],'127.0.0.1'));
  $this->denied(fn()=>$this->terminalContext($f),429);$this->assertDatabaseCount('labor_terminal_contexts',0);
 }
 public function test_pin_reset_does_not_change_global_password_or_personal_binding():void {
  $f=$this->terminalFixtures();$hash=$f['u']->password;app(LaborTerminals::class)->pin($this->responsible,$f['e']->organization_id,$f['period']->id,'135790');$this->assertSame($hash,$f['u']->fresh()->password);
  $this->assertSame('applied',app(LaborAttendance::class)->mark($f['e']->organization_id,$f['credential']['secret'],$this->personalData($f))->result);
 }
 public function test_terminal_revocation_and_authority_revocation_recheck_every_operation():void {
  $f=$this->terminalFixtures();$d=$this->terminalData($this->terminalContext($f));app(LaborTerminals::class)->revoke($this->responsible,$f['e']->organization_id,$f['terminal']['id']);$this->denied(fn()=>$this->terminalMark($f,$d));
  $t=app(LaborTerminals::class)->activate($this->responsible,$f['e']->organization_id,['point_id'=>$f['point'],'label'=>'Otra ficticia','mode'=>'kiosk','challenge_seconds'=>30]);$f['terminal']=$t;$d=$this->terminalData($this->terminalContext($f));
  $id=DB::table('labor_authorities')->where('user_id',$this->responsible->id)->where('capability','terminal.operate')->value('id');app(LaborAuthorities::class)->revoke($this->dual,$f['e']->organization_id,$id);$this->denied(fn()=>$this->terminalMark($f,$d));
 }
 public function test_assisted_capture_has_real_author_and_no_personal_acceptance():void {
  $f=$this->terminalFixtures('portable');$org=$f['e']->organization_id;$before=DB::table('employee_account_links')->where('id',$f['l']->id)->first();
  $ctx=app(LaborTerminals::class)->assist($this->responsible,$org,$f['terminal']['id'],$f['period']->id,'Trabajador sin teléfono');$r=$this->terminalMark($f,$this->terminalData($ctx));$this->assertSame($this->responsible->id,$r->user_id);$this->assertNull($r->link_id);
  $capture=DB::table('labor_terminal_captures')->first();$this->assertSame('assisted',$capture->method);$this->assertSame($this->responsible->id,$capture->author_user_id);$this->assertSame('Trabajador sin teléfono',$capture->reason);$this->assertEquals($before,DB::table('employee_account_links')->where('id',$f['l']->id)->first());
 }
 public function test_assistance_requires_its_own_scoped_capability():void {
  $f=$this->terminalFixtures('portable');$org=$f['e']->organization_id;$id=DB::table('labor_authorities')->where('user_id',$this->responsible->id)->where('capability','terminal.assist')->value('id');app(LaborAuthorities::class)->revoke($this->dual,$org,$id);
  $this->denied(fn()=>app(LaborTerminals::class)->assist($this->responsible,$org,$f['terminal']['id'],$f['period']->id,'Sin teléfono disponible'));
 }
 public function test_qr_expiry_and_idempotent_receipt_recovery_after_expiry():void {
  $f=$this->terminalFixtures('portable');$org=$f['e']->organization_id;$c=app(LaborTerminals::class)->challenge($this->responsible,$org,$f['terminal']['id']);$d=$this->personalData($f)+['challenge'=>$c['token']];$r=app(LaborAttendance::class)->mark($org,$f['credential']['secret'],$d);
  $this->travel(31)->seconds();$this->assertSame($r->id,app(LaborAttendance::class)->mark($org,$f['credential']['secret'],$d)->id);
  $d=$this->personalData($f,'break_start')+['challenge'=>$c['token']];$this->denied(fn()=>app(LaborAttendance::class)->mark($org,$f['credential']['secret'],$d),409);$this->assertDatabaseCount('labor_attendance_commands',1);
 }
 public function test_qr_requires_personal_binding_and_does_not_duplicate_same_intent():void {
  $f=$this->terminalFixtures('portable');$org=$f['e']->organization_id;$c=app(LaborTerminals::class)->challenge($this->responsible,$org,$f['terminal']['id']);$d=$this->personalData($f)+['challenge'=>$c['token']];
  $this->denied(fn()=>app(LaborAttendance::class)->mark($org,'wrong',$d));app(LaborAttendance::class)->mark($org,$f['credential']['secret'],$d);$d['command_id']=(string)Str::uuid();$this->denied(fn()=>app(LaborAttendance::class)->mark($org,$f['credential']['secret'],$d),409);
 }
 public function test_cross_organization_terminal_and_worker_context_are_rejected():void {
  $f=$this->terminalFixtures();$this->denied(fn()=>LaborTerminals::authorize($this->employerB->id,$f['terminal']['secret']));$d=$this->terminalData($this->terminalContext($f));$d['employment_id']=999999;$this->denied(fn()=>$this->terminalMark($f,$d));
 }
 public function test_terminal_actions_and_resident_pages_render_without_admin_exposure():void {
  $f=$this->terminalFixtures();$org=$f['e']->organization_id;$this->ownIdentity($this->responsible);$this->get(route('labor.flow.terminal.index',$org,false))->assertOk()->assertSee('Activar terminal');
  $this->withCookie('acerca_labor_kiosk',$org.':'.$f['terminal']['secret'])->get(route('labor.flow.terminal.kiosk',$org,false))->assertOk()->assertSee('PIN laboral')->assertDontSee('Panel de gestión')->assertDontSee($f['e']->display_name);
  $this->get(route('labor.flow.terminal.index',$org,false))->assertForbidden();$this->get(route('employee.home',[],false))->assertForbidden();
 }
 public function test_activation_invalidates_resident_authentication():void {
  $f=$this->terminalFixtures();$org=$f['e']->organization_id;$this->ownIdentity($this->responsible);
  $this->withHeader('Origin','http://localhost')->post(route('labor.flow.terminal.activate',$org,false),['point_id'=>$f['point'],'label'=>'Kiosco local ficticio','mode'=>'kiosk','challenge_seconds'=>30])->assertRedirect(route('labor.flow.terminal.kiosk',$org))->assertCookie('acerca_labor_kiosk');$this->assertGuest();
 }
 public function test_geographic_discrepancy_in_kiosk_preserves_pending_declaration():void {
  $f=$this->terminalFixtures();$org=$f['e']->organization_id;config(['attendance.geolocation_enabled'=>true]);app(LaborAuthorities::class)->grant($this->dual,$org,['user_id'=>$this->responsible->id,'capability'=>'geo.policy','expires_at'=>now()->addDay()->toIso8601String(),'verified_reference'=>'Geo policy ficticia']);
  app(LaborGeolocation::class)->configure($this->responsible,$org,['mode'=>'required','min_radius'=>20,'max_radius'=>500,'max_accuracy'=>50,'max_age'=>60,'timeout_seconds'=>10]);$ctx=$this->terminalContext($f);$d=$this->terminalData($ctx)+['geo'=>['status'=>'denied','token'=>$ctx['geo']['token']]];$this->assertSame('pending_review',$this->terminalMark($f,$d)->result);$this->assertSame(0,DB::table('labor_attendance_streams')->value('revision'));$this->assertDatabaseCount('labor_terminal_captures',1);
 }
 public function test_pin_revocation_does_not_remove_other_legitimate_access():void {
  $f=$this->terminalFixtures();$org=$f['e']->organization_id;app(LaborTerminals::class)->revokePin($this->responsible,$org,$f['period']->id);$this->denied(fn()=>$this->terminalContext($f));$this->assertSame('applied',app(LaborAttendance::class)->mark($org,$f['credential']['secret'],$this->personalData($f))->result);
 }

 public function test_cancel_or_next_identity_invalidates_previous_unused_context():void {
  $f=$this->terminalFixtures();$d=$this->terminalData($this->terminalContext($f));app(LaborTerminals::class)->cancel($f['e']->organization_id,$f['terminal']['secret']);$this->denied(fn()=>$this->terminalMark($f,$d));
  $d=$this->terminalData($this->terminalContext($f));$new=$this->terminalContext($f);$this->denied(fn()=>$this->terminalMark($f,$d));$this->assertSame('applied',$this->terminalMark($f,$this->terminalData($new))->result);
 }
 public function test_collective_challenge_allows_two_workers_with_independent_credentials():void {
  $f=$this->terminalFixtures('portable');$org=$f['e']->organization_id;$user=$this->newIdentity(username:'segunda.persona');$identifier=DB::table('employee_access_identifiers')->where('organization_id',$org)->where('user_id',$user->id)->first();$e=$this->person($identifier->id);$p=$this->periodFor($e,$f['employer']);$grant=DB::table('employee_access_grants')->where('organization_id',$org)->where('user_id',$user->id)->first();$r=$this->cmd('account.propose',['revision'=>$e->revision,'identifier_revision'=>$identifier->revision,'grant_revision'=>$grant->revision,'verification_method'=>'in_person'],$e->id);$link=DB::table('employee_account_links')->find($r[0]['subject']);$this->cmd('own.accept',['revision'=>$link->revision,'current_password'=>'IdentityPassword2026'],$link->id,actor:$user);
  app(LaborCenters::class)->policy($this->responsible,$org,$p->id,'any_active');$binding=app(\App\Attendance\LaborBinding::class);$request=$binding->request($user,$org,['employment_id'=>$p->id,'center_id'=>$f['center'],'browser_label'=>'Segundo teléfono ficticio','confirm'=>true]);$binding->decide($this->responsible,$org,$request['request_id'],true);$credential=$binding->consume($user,$org,$request['request_id'],$request['nonce']);$f2=array_replace($f,['e'=>$e,'u'=>$user,'l'=>$link,'period'=>$p,'credential'=>$credential]);
  $qr=app(LaborTerminals::class)->challenge($this->responsible,$org,$f['terminal']['id']);foreach([$f,$f2] as $person)$this->assertSame('applied',app(LaborAttendance::class)->mark($org,$person['credential']['secret'],$this->personalData($person)+['challenge'=>$qr['token']])->result);$this->assertDatabaseCount('labor_terminal_captures',2);$this->assertDatabaseCount('labor_attendance_streams',2);
 }
 public function test_portable_screen_and_scoped_resident_cannot_use_other_center():void {
  $f=$this->terminalFixtures('portable');$org=$f['e']->organization_id;$this->ownIdentity($this->responsible);$this->withCookie(\App\Http\Controllers\LaborTerminalController::cookie($org),$f['terminal']['secret'])->get(route('labor.flow.terminal.show',$org,false))->assertOk()->assertSee('Generar QR dinámico')->assertSee('Captura asistida');
  $a=DB::table('labor_authorities')->where('user_id',$this->responsible->id)->where('capability','terminal.operate')->value('id');app(LaborAuthorities::class)->revoke($this->dual,$org,$a);app(LaborAuthorities::class)->grant($this->dual,$org,['user_id'=>$this->responsible->id,'capability'=>'terminal.operate','employer_entity_id'=>$f['employer']->id,'center_id'=>$f['center'],'expires_at'=>now()->addDay()->toIso8601String(),'verified_reference'=>'Resident limited fixture']);
  $center=app(LaborCenters::class)->create($this->responsible,$org,['employer_entity_id'=>$f['employer']->id,'kind'=>'work','name'=>'Obra no delegada ficticia']);$point=app(LaborCenters::class)->point($this->responsible,$org,$center,'Otro acceso');$this->denied(fn()=>app(LaborTerminals::class)->activate($this->responsible,$org,['point_id'=>$point,'label'=>'Forbidden','mode'=>'kiosk','challenge_seconds'=>30]));
 }

 public function test_kiosk_exit_requires_password_and_expires_cookie_on_exact_root_path():void {
  $f=$this->terminalFixtures();$org=$f['e']->organization_id;$this->withCookie('acerca_labor_kiosk',$org.':'.$f['terminal']['secret'])->withHeader('Origin','http://localhost');
  $this->post(route('labor.flow.terminal.exit.confirm',$org,false),['current_password'=>'wrong'])->assertForbidden();
  $this->responsible->forceFill(['password'=>Hash::make('ExitFicticio2026!')])->save();
  $this->post(route('labor.flow.terminal.exit.confirm',$org,false),['current_password'=>'ExitFicticio2026!'])->assertRedirect(route('login'))->assertCookieExpired('acerca_labor_kiosk');$this->assertNotNull(DB::table('labor_terminals')->where('id',$f['terminal']['id'])->value('revoked_at'));
 }
}
