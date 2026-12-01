<?php
namespace Tests\Feature;
use App\Attendance\{LaborBinding,LaborAuthorities};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreatesLaborDomain;
use Tests\TestCase;
class LaborBinding504Test extends TestCase {
 use RefreshDatabase,CreatesLaborDomain;
 protected function setUp():void{parent::setUp();$this->laborFixtures();config(['attendance.privacy_enabled'=>true,'attendance.binding_enabled'=>true]);}
 private function fixture():array {
  [$e,$u,$l]=$this->linkPerson();$p=$this->periodFor($e,$this->patron());
  $this->cmd('own.accept',['revision'=>$l->revision,'current_password'=>'IdentityPassword2026'],$l->id,actor:$u);
  DB::table('labor_onboarding_operators')->insert(['organization_id'=>$e->organization_id,'user_id'=>$this->dual->id,'expires_at'=>now()->addDay()]);
  foreach(['binding.manage','binding.configure'] as $cap)app(LaborAuthorities::class)->grant($this->dual,$e->organization_id,['user_id'=>$this->responsible->id,'capability'=>$cap,'expires_at'=>now()->addHours(8)->toIso8601String(),'verified_reference'=>'Ficticia independiente']);
  return [$e,$u,$l,$p];
 }
 private function denied(callable $f,int $code):void{try{$f();$this->fail('Expected denial');}catch(\Symfony\Component\HttpKernel\Exception\HttpException $x){$this->assertSame($code,$x->getStatusCode());}}
 public function test_simple_default_single_consumption_isolation_and_own_revocation():void {
  [$e,$u,$l,$p]=$this->fixture();$s=app(LaborBinding::class);
  $r=$s->request($u,$e->organization_id,['employment_id'=>$p->id,'browser_label'=>'Mi teléfono','confirm'=>true]);
  $this->assertSame(5,$r['request_minutes']);$this->assertSame('simple',$r['mode']);$this->assertNull($r['number']);
  $this->denied(fn()=>$s->consume($u,$e->organization_id,$r['request_id'],$r['nonce']),409);
  $s->decide($this->responsible,$e->organization_id,$r['request_id'],true);
  $this->denied(fn()=>$s->consume($u,$e->organization_id,$r['request_id'],str_repeat('a',64)),403);
  $c=$s->consume($u,$e->organization_id,$r['request_id'],$r['nonce']);
  $this->denied(fn()=>$s->consume($u,$e->organization_id,$r['request_id'],$r['nonce']),409);
  $this->assertSame($e->id,DB::transaction(fn()=>$s->authenticate($e->organization_id,$c['secret']))[3]->id);
  $this->denied(fn()=>DB::transaction(fn()=>$s->authenticate($this->employerB->id,$c['secret'])),403);
  $this->assertDatabaseCount('labor_browser_credentials',1);
  $s->revoke($u,$e->organization_id,$c['id']);
  $this->denied(fn()=>DB::transaction(fn()=>$s->authenticate($e->organization_id,$c['secret'])),403);
  $this->assertSame('active',DB::table('employee_access_grants')->find($l->grant_id)->status);
 }
 public function test_numeric_attempts_persist_and_automatic_is_explicit():void {
  [$e,$u,$l,$p]=$this->fixture();$s=app(LaborBinding::class);
  $policy=['mode'=>'numeric','request_minutes'=>5,'attempts'=>3,'browser_limit'=>2,'credential_days'=>90,'revision'=>0];
  $s->configure($this->responsible,$e->organization_id,$policy);
  $r=$s->request($u,$e->organization_id,['employment_id'=>$p->id,'browser_label'=>'Teléfono','confirm'=>true]);
  $this->assertMatchesRegularExpression('/^[0-9]{4}$/',$r['number']);
  $this->denied(fn()=>$s->decide($this->responsible,$e->organization_id,$r['request_id'],true,'0000'),422);
  $s->decide($this->responsible,$e->organization_id,$r['request_id'],true,$r['number']);
  $this->assertSame(1,DB::table('labor_binding_requests')->find($r['request_id'])->attempts);
  $s->consume($u,$e->organization_id,$r['request_id'],$r['nonce']);
  $s->configure($this->responsible,$e->organization_id,array_replace($policy,['mode'=>'automatic','revision'=>1,'request_minutes'=>10]));
  $r=$s->request($u,$e->organization_id,['employment_id'=>$p->id,'browser_label'=>'Segundo','confirm'=>true]);
  $this->assertSame(10,$r['request_minutes']);$s->consume($u,$e->organization_id,$r['request_id'],$r['nonce']);
  $r=$s->request($u,$e->organization_id,['employment_id'=>$p->id,'browser_label'=>'Tercero','confirm'=>true]);
  $this->denied(fn()=>$s->consume($u,$e->organization_id,$r['request_id'],$r['nonce']),409);
  $this->assertDatabaseCount('labor_browser_credentials',2);
 }
}
