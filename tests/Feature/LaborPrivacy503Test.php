<?php
namespace Tests\Feature;
use App\Attendance\{LaborPrivacy,LaborControl,LaborAuthorities};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreatesLaborDomain;
use Tests\TestCase;
class LaborPrivacy503Test extends TestCase {
 use RefreshDatabase,CreatesLaborDomain;
 protected function setUp():void {parent::setUp();$this->laborFixtures();config(['attendance.privacy_enabled'=>true]);}
 private function authority(string $cap='privacy.manage',?int $user=null,?int $parent=null): int {
  DB::table('labor_onboarding_operators')->insertOrIgnore(['organization_id'=>$this->employerA->id,'user_id'=>$this->dual->id,'expires_at'=>now()->addDays(3)]);
  return app(LaborAuthorities::class)->grant($this->dual,$this->employerA->id,['user_id'=>$user??$this->responsible->id,'capability'=>$cap,'expires_at'=>now()->addDay()->toIso8601String(),'verified_reference'=>'Comprobación ficticia independiente']);
 }
 private function denied(callable $f,int $code):void {try{$f();$this->fail('Expected denial');}catch(\Symfony\Component\HttpKernel\Exception\HttpException $e){$this->assertSame($code,$e->getStatusCode());}}
 public function test_independent_onboarding_no_commercial_bypass_and_transitive_revoke():void {
  $this->assertNull(LaborControl::authority($this->responsible,$this->employerA->id,'privacy.manage'));
  $id=$this->authority();$delegation=$this->authority('authority.delegate');
  $this->assertNotNull(LaborControl::authority($this->responsible,$this->employerA->id,'privacy.manage'));
  $this->assertNull(LaborControl::authority($this->dual,$this->employerA->id,'privacy.manage'));
  $this->assertNull(LaborControl::authority($this->responsible,$this->employerB->id,'privacy.manage'));
  $child=app(LaborAuthorities::class)->grant($this->responsible,$this->employerA->id,['user_id'=>$this->employee->id,'capability'=>'privacy.manage','parent_id'=>$id,'expires_at'=>now()->addHours(2)->toIso8601String(),'verified_reference'=>'Delegación ficticia limitada']);
  $this->assertNotNull(LaborControl::authority($this->employee,$this->employerA->id,'privacy.manage'));
  app(LaborAuthorities::class)->revoke($this->dual,$this->employerA->id,$id);
  $this->assertNull(LaborControl::authority($this->employee,$this->employerA->id,'privacy.manage'));
  $this->denied(fn()=>app(LaborAuthorities::class)->grant($this->dual,$this->employerA->id,['user_id'=>$this->dual->id,'capability'=>'privacy.manage','expires_at'=>now()->addDay()->toIso8601String(),'verified_reference'=>'No autoasignación']),403);
 }
 public function test_sanitized_immutable_version_exact_receipt_and_concurrent_new_publication():void {
  $this->authority();[$e,$u,$link]=$this->linkPerson();$p=$this->patron();$this->periodFor($e,$p);
  $this->cmd('own.accept',['revision'=>$link->revision,'current_password'=>'IdentityPassword2026'],$link->id,actor:$u);
  $svc=app(LaborPrivacy::class);
  $input=['revision'=>0,'title'=>'Aviso ficticio','text'=>'# Prueba <script>alert(1)</script><img src="https://invalid.test/x">','effective_at'=>now()->toIso8601String()];
  $svc->save($this->responsible,$e->organization_id,$p->id,$input);
  $v=$svc->publish($this->responsible,$e->organization_id,$p->id,1);
  $this->assertStringNotContainsString('<script>',$v->content_html);$this->assertStringNotContainsString('<img',$v->content_html);
  $svc->visible($u,$e->organization_id,$v->id);$this->assertDatabaseCount('labor_privacy_receipts',0);
  $svc->save($this->responsible,$e->organization_id,$p->id,$input);
  $v2=$svc->publish($this->responsible,$e->organization_id,$p->id,1);
  $r=$svc->receive($u,$e->organization_id,$v->id,$v->content_hash);
  $this->assertSame($r->id,$svc->receive($u,$e->organization_id,$v->id,$v->content_hash)->id);
  $this->assertSame($link->id,$r->link_id);$this->assertDatabaseCount('labor_privacy_receipts',1);
  $this->denied(fn()=>$svc->receive($this->responsible,$e->organization_id,$v->id,$v->content_hash),403);
  $this->denied(fn()=>$svc->receive($u,$e->organization_id,$v->id,str_repeat('0',64)),409);
  $this->denied(fn()=>$svc->visible($u,$this->employerB->id,$v->id),403);
  DB::table('employee_access_grants')->where('id',$link->grant_id)->update(['status'=>'historical']);
  $this->assertSame($v2->id,$svc->visible($u,$e->organization_id,$v2->id)[0]->id);
  $this->expectException(\Illuminate\Database\QueryException::class);
  DB::table('labor_privacy_versions')->where('id',$v->id)->update(['title'=>'mutación']);
 }
 public function test_flag_off_and_stale_draft():void {
  $this->authority();$p=$this->patron();$svc=app(LaborPrivacy::class);
  $input=['revision'=>0,'title'=>'Aviso ficticio','text'=>'Documento de prueba','effective_at'=>now()->toIso8601String()];
  $svc->save($this->responsible,$this->employerA->id,$p->id,$input);
  $this->denied(fn()=>$svc->save($this->responsible,$this->employerA->id,$p->id,$input),409);
  config(['attendance.privacy_enabled'=>false]);
  $this->denied(fn()=>$svc->publish($this->responsible,$this->employerA->id,$p->id,1),404);
 }
}
