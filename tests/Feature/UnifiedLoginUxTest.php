<?php
namespace Tests\Feature;
use App\Models\User;
use App\Identity\LoginIdentityResolver;
use App\Http\Requests\LoginRequest;
use App\Security\AccountPasswordRules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;
class UnifiedLoginUxTest extends TestCase
{
 use RefreshDatabase;
 private function normalize(array $data): LoginRequest {
  $r=LoginRequest::create('/login','POST',$data);$r->setContainer(app());
  (new \ReflectionMethod($r,'prepareForValidation'))->invoke($r);return $r;
 }
 public function test_unified_username_and_legacy_share_limiter_fingerprint():void {
  config(['identity.enabled'=>true]);$r=$this->normalize(['mode'=>'unified','identifier'=>'  AURORA.USER ']);
  $old=$this->normalize(['mode'=>'username','username'=>'aurora.user']);
  $resolver=new LoginIdentityResolver;
  $this->assertSame($resolver->fingerprint($old),$resolver->fingerprint($r));
  $this->assertSame('username',$r->input('mode'));
 }
 public function test_email_and_feature_disabled_follow_original_email_contract():void {
  config(['identity.enabled'=>true]);$r=$this->normalize(['mode'=>'unified','identifier'=>' Person@example.test ']);
  $this->assertSame('legacy',$r->input('mode'));$this->assertSame('person@example.test',(new LoginIdentityResolver)->fingerprint($r));
  config(['identity.enabled'=>false]);$r=$this->normalize(['mode'=>'unified','identifier'=>'aurora.user']);$this->assertSame('legacy',$r->input('mode'));
 }
 public function test_numeric_username_is_not_inferred_as_employee_number_and_zeros_survive():void {
  config(['identity.enabled'=>true]);$r=$this->normalize(['mode'=>'unified','identifier'=>'0007']);
  $this->assertTrue($r->attributes->get('unified_invalid'));$this->assertNull((new LoginIdentityResolver)->resolve($r));
  $r=$this->normalize(['mode'=>'employee_number','company_code'=>'AUR','employee_number'=>'0007']);
  $this->assertSame('0007',$r->input('employee_number'));$this->assertSame('employee:AUR|0007',(new LoginIdentityResolver)->fingerprint($r));
 }
 public function test_unified_login_uses_existing_authentication_and_revocation():void {
  config(['identity.enabled'=>true]);$u=User::factory()->create(['username'=>'aurora.user','password'=>bcrypt('SharedPassword1'),'activation_pending'=>false,'is_active'=>true]);
  $this->post('/login',['mode'=>'unified','identifier'=>'AURORA.USER','password'=>'SharedPassword1'])->assertRedirect();$this->assertAuthenticatedAs($u);
  $this->post('/logout');$u->forceFill(['is_active'=>false])->save();
  $this->post('/login',['mode'=>'unified','identifier'=>'aurora.user','password'=>'SharedPassword1'])->assertSessionHasErrors('email');$this->assertGuest();
 }
 public function test_old_links_render_two_modes_and_generic_failure_does_not_echo_password():void {
  config(['identity.enabled'=>true]);foreach(['legacy','username','personal_email','unified'] as $mode){$this->get('/login?mode='.$mode)->assertOk()->assertSee('Correo o usuario')->assertSee('name="identifier"',false)->assertDontSee('name="company_code"',false);}
  $this->get('/login?mode=employee_number')->assertOk()->assertSee('name="employee_number"',false)->assertDontSee('name="identifier"',false);
  $this->post('/login',['mode'=>'unified','identifier'=>'nobody.user','password'=>'SecretNeverEcho1'])->assertSessionHasErrors('email');$this->get('/login')->assertDontSee('SecretNeverEcho1');
 }
 public function test_shared_password_rules_match_public_contract():void {
  foreach(['Abcdefg1'=>true,'abcdefg1'=>false,'ABCDEFG1'=>false,'Abcdefgh'=>false,'Abc1'=>false,str_repeat('a',70).'B1'=>true,str_repeat('a',71).'B1'=>false] as $value=>$valid){$v=Validator::make(['password'=>$value,'password_confirmation'=>$value],['password'=>AccountPasswordRules::rules()]);$this->assertSame($valid,$v->passes());}
  $this->assertFalse(Validator::make(['password'=>'Abcdefg1','password_confirmation'=>'different'],['password'=>AccountPasswordRules::rules()])->passes());
 }
 public function test_switching_unified_and_old_username_forms_cannot_reset_attempt_limit():void {
  config(['identity.enabled'=>true]);User::factory()->create(['username'=>'limit.aurora','activation_pending'=>false,'is_active'=>true]);
  for($i=0;$i<5;$i++) {
   $data=$i%2===0?['mode'=>'unified','identifier'=>'LIMIT.AURORA']:['mode'=>'username','username'=>'limit.aurora'];
   $this->post('/login',$data+['password'=>'wrong'])->assertSessionHasErrors('email');
  }
  $this->post('/login',['mode'=>'unified','identifier'=>'limit.aurora','password'=>'wrong'])->assertStatus(429)->assertSee('data-login-lockout-form',false);
 }
}
