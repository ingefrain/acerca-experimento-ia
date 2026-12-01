<?php
namespace Tests\Feature;
use App\Attendance\{LaborTerminals,LaborGeolocation,LaborAuthorities};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB,Hash,RateLimiter};
use Tests\Concerns\CreatesTerminals508;
use Tests\TestCase;
class LaborUxStabilityTest extends TestCase {
 use RefreshDatabase,CreatesTerminals508;
 public function test_mark_and_identify_budgets_do_not_block_first_kiosk_exit():void {
  $f=$this->terminalFixtures();$org=$f['e']->organization_id;$this->responsible->forceFill(['password'=>Hash::make('Ficticio2026!')])->save();
  $this->withCredentials()->withCookie('acerca_labor_kiosk',$org.':'.$f['terminal']['secret'])->withHeader('Origin','http://localhost');
  for($i=0;$i<8;$i++)$this->postJson(route('labor.flow.terminal.kiosk.identify',$org,false),['number'=>$f['number'],'pin'=>'246810'])->assertOk();
  $d=$this->terminalData($this->terminalContext($f));
  for($i=0;$i<8;$i++)$this->postJson(route('labor.flow.terminal.kiosk.mark',$org,false),$d)->assertOk();
  $this->assertDatabaseCount('labor_attendance_commands',1);
  $this->post(route('labor.flow.terminal.exit.confirm',$org,false),['current_password'=>'Ficticio2026!'])->assertRedirect(route('login'))->assertCookieExpired('acerca_labor_kiosk');
 }
 public function test_password_budget_remains_five_and_two_terminals_share_an_ip_safely():void {
  $f=$this->terminalFixtures();$org=$f['e']->organization_id;$this->responsible->forceFill(['password'=>Hash::make('Ficticio2026!')])->save();
  $other=app(LaborTerminals::class)->activate($this->responsible,$org,['point_id'=>$f['point'],'mode'=>'kiosk','label'=>'Segunda terminal ficticia','challenge_seconds'=>30]);
  $this->withCredentials()->withCookie('acerca_labor_kiosk',$org.':'.$f['terminal']['secret'])->withHeader('Origin','http://localhost');
  for($i=0;$i<5;$i++)$this->postJson(route('labor.flow.terminal.exit.confirm',$org,false),['current_password'=>'wrong'])->assertForbidden();
  $this->postJson(route('labor.flow.terminal.exit.confirm',$org,false),['current_password'=>'Ficticio2026!'])->assertStatus(429);
  $this->withCredentials()->withCookie('acerca_labor_kiosk',$org.':'.$other['secret'])->post(route('labor.flow.terminal.exit.confirm',$org,false),['current_password'=>'Ficticio2026!'])->assertRedirect(route('login'));
  $this->assertNull(DB::table('labor_terminals')->where('id',$f['terminal']['id'])->value('revoked_at'));
 }
 public function test_pin_failures_still_accumulate_across_terminals():void {
  $f=$this->terminalFixtures();$org=$f['e']->organization_id;$other=app(LaborTerminals::class)->activate($this->responsible,$org,['point_id'=>$f['point'],'mode'=>'kiosk','label'=>'Segunda ficticia','challenge_seconds'=>30]);
  $this->withHeader('Origin','http://localhost');
  for($i=0;$i<5;$i++)$this->withCredentials()->withCookie('acerca_labor_kiosk',$org.':'.($i%2?$other['secret']:$f['terminal']['secret']))->postJson(route('labor.flow.terminal.kiosk.identify',$org,false),['number'=>$f['number'],'pin'=>'999999'])->assertForbidden();
  $this->withCredentials()->withCookie('acerca_labor_kiosk',$org.':'.$other['secret'])->postJson(route('labor.flow.terminal.kiosk.identify',$org,false),['number'=>$f['number'],'pin'=>'246810'])->assertStatus(429);
 }
 public function test_authenticated_users_and_operations_have_separate_route_budgets_on_one_ip():void {
  $f=$this->terminalFixtures('portable');$org=$f['e']->organization_id;
  $keys=[];
  foreach([$this->responsible,$this->dual] as $user)foreach(['labor.flow.terminal.challenge','labor.flow.terminal.pin'] as $name){
   $request=\Illuminate\Http\Request::create('/','POST',server:['REMOTE_ADDR'=>'127.0.0.1']);$request->setUserResolver(fn()=>$user);
   $route=new \Illuminate\Routing\Route('POST','laboral/{org}',fn()=>null);$route->name($name);$route->bind(\Illuminate\Http\Request::create('/laboral/'.$org));$request->setRouteResolver(fn()=>$route);
   $limit=(RateLimiter::limiter('labor-terminal-10'))($request);$this->assertSame(10,$limit->maxAttempts);$keys[]=$limit->key;
  }
  $this->assertCount(4,array_unique($keys));
 }
 public function test_geo_preview_is_authorized_advisory_and_policy_off_has_no_location_control():void {
  $f=$this->terminalFixtures();$org=$f['e']->organization_id;config(['attendance.geolocation_enabled'=>true]);
  foreach(LaborGeolocation::CAPS as $cap)app(LaborAuthorities::class)->grant($this->dual,$org,['user_id'=>$this->responsible->id,'capability'=>$cap,'expires_at'=>now()->addDay()->toIso8601String(),'verified_reference'=>'UX ficticia']);
  $service=app(LaborGeolocation::class);$policy=['mode'=>'required','min_radius'=>20,'max_radius'=>500,'max_accuracy'=>50,'max_age'=>60,'timeout_seconds'=>10];$id=$service->configure($this->responsible,$org,$policy);
  $service->fence($this->responsible,$org,['policy_id'=>$id,'center_id'=>$f['center'],'latitude'=>0,'longitude'=>0,'radius'=>100]);
  $context=$this->terminalContext($f);$this->assertSame(100,$context['geo']['fence']['radius']);$this->assertTrue($context['geo']['fence']['valid']);
  $this->ownIdentity($this->responsible);$this->get(route('labor.flow.geo',$org,false))->assertOk()->assertSee('Configuración avanzada: coordenadas verificadas')->assertSee('Esquema local, no mapa cartográfico');
  $service->configure($this->responsible,$org,array_replace($policy,['mode'=>'off']));$this->assertNull($this->terminalContext($f)['geo']);
 }
}
