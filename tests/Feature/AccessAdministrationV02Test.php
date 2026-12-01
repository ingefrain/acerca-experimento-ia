<?php
namespace Tests\Feature;
use App\Attendance\{AuthorityAccess,AuthorityProfiles,LaborAuthorities,LaborControl};
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreatesSchedules509;
use Tests\TestCase;
class AccessAdministrationV02Test extends TestCase {
 use RefreshDatabase,CreatesSchedules509;
 private function fixture():array{$f=$this->schedulesFixture();$f['u']->organizations()->syncWithoutDetaching([$f['e']->organization_id=>['role'=>'organization_viewer','is_active'=>true]]);return $f;}
 private function input(array $f):array{return ['profile'=>'resident','user_id'=>$f['u']->id,'employer_entity_id'=>$f['employer']->id,'center_id'=>$f['center'],'expiry_mode'=>'day','last_valid_day'=>'2026-12-03','expiry_timezone'=>'America/Mexico_City','verified_reference'=>'Comprobación ficticia de acceso'];}
 public function test_preview_is_read_only_confirmation_and_retry_do_not_duplicate():void{
  $f=$this->fixture();$org=$f['e']->organization_id;$service=app(AuthorityAccess::class);$n=DB::table('labor_authorities')->count();$a=DB::table('labor_control_events')->count();$review=$service->preview($this->dual,$org,$this->input($f));$this->assertCount(6,$review['plan']['new']);$this->assertDatabaseCount('labor_authorities',$n);$this->assertDatabaseCount('labor_control_events',$a);
  $this->assertCount(6,$service->confirm($this->dual,$org,$review['token']));$this->denied509(fn()=>$service->confirm($this->dual,$org,$review['token']),409);$this->assertDatabaseCount('labor_authorities',$n+6);
  $before=DB::table('labor_authorities')->get()->toJson();$again=$service->preview($this->dual,$org,array_replace($this->input($f),['last_valid_day'=>'2027-01-01']));$this->assertCount(0,$again['plan']['new']);$this->assertCount(6,$again['plan']['kept']);$this->assertSame([],$service->confirm($this->dual,$org,$again['token']));$this->assertSame($before,DB::table('labor_authorities')->get()->toJson());
 }
 public function test_stale_preview_wrong_actor_org_and_tampered_token_reject():void{
  $f=$this->fixture();$org=$f['e']->organization_id;$s=app(AuthorityAccess::class);$v=$s->preview($this->dual,$org,$this->input($f));
  $this->denied509(fn()=>$s->confirm($this->responsible,$org,$v['token']),403);$this->denied509(fn()=>$s->confirm($this->dual,$this->employerB->id,$v['token']),403);$this->denied509(fn()=>$s->confirm($this->dual,$org,'tampered'),422);
  app(AuthorityProfiles::class)->grant($this->dual,$org,$this->input($f));$this->denied509(fn()=>$s->confirm($this->dual,$org,$v['token']),409);
 }
 public function test_existing_broader_grant_is_not_duplicated_or_extended():void{
  $f=$this->fixture();$org=$f['e']->organization_id;$id=app(LaborAuthorities::class)->grant($this->dual,$org,['user_id'=>$f['u']->id,'capability'=>'terminal.operate','expires_at'=>now()->addHour()->toIso8601String(),'verified_reference'=>'Cobertura ficticia organizacional']);$before=DB::table('labor_authorities')->find($id);
  $s=app(AuthorityAccess::class);$p=$s->preview($this->dual,$org,$this->input($f));$this->assertCount(5,$p['plan']['new']);$this->assertArrayHasKey('terminal.operate',$p['plan']['kept']);$s->confirm($this->dual,$org,$p['token']);$this->assertEquals($before,DB::table('labor_authorities')->find($id));
 }
 public function test_incompatible_scope_and_self_assignment_rejected_before_review():void{
  $f=$this->fixture();$org=$f['e']->organization_id;$this->denied509(fn()=>app(AuthorityAccess::class)->preview($this->dual,$org,array_replace($this->input($f),['profile'=>'custom','capabilities'=>['adjustments.resolve']])),422);$this->denied509(fn()=>app(AuthorityAccess::class)->preview($this->dual,$org,array_replace($this->input($f),['user_id'=>$this->dual->id])),403);
 }
 public function test_grouping_never_combines_different_scopes_into_a_profile():void{
  $f=$this->fixture();$org=$f['e']->organization_id;app(AuthorityProfiles::class)->grant($this->dual,$org,$this->input($f));$rows=DB::table('labor_authorities')->where('user_id',$f['u']->id)->get();$groups=AuthorityAccess::groups($org,$f['u'],$rows);$this->assertCount(1,$groups);$this->assertSame('Coincide con Residente de obra',$groups->first()['profile']);
  DB::table('labor_authorities')->where('id',$rows->first()->id)->update(['revoked_at'=>now(),'revoked_by'=>$this->dual->id]);$rows=DB::table('labor_authorities')->where('user_id',$f['u']->id)->get();$this->assertStringStartsWith('Configuración personalizada',AuthorityAccess::groups($org,$f['u'],$rows)->first()['profile']);$f['u']->forceFill(['is_active'=>false])->save();$this->assertSame('Sin facultades efectivas',AuthorityAccess::groups($org,$f['u'],$rows)->first()['profile']);
 }
 public function test_http_users_paginate_distinct_people_and_preserve_search():void{
  $f=$this->fixture();$org=$f['e']->organization_id;
  for($i=1;$i<=23;$i++){$u=User::factory()->create(['name'=>sprintf('Lista Ficticia %02d',$i),'username'=>'lista'.$i,'is_active'=>true,'activation_pending'=>false]);$u->organizations()->attach($org,['role'=>'organization_viewer','is_active'=>true]);foreach(['employee.view','history.view'] as $cap)app(LaborAuthorities::class)->grant($this->dual,$org,['user_id'=>$u->id,'capability'=>$cap,'expires_at'=>now()->addDay()->toIso8601String(),'verified_reference'=>'Listado ficticio paginado']);}
  $this->ownIdentity($this->dual);$listing=$this->get(route('labor.flow.onboarding',['org'=>$org,'q'=>'Lista','page'=>3]))->assertOk()->assertSee('Lista Ficticia 21')->assertSee('admin-pagination')->assertSee('aria-current="page"',false)->assertSee('q=Lista',false)->assertSee('data-row-link',false)->assertDontSee('<svg class="w-5 h-5"',false);
  $this->get(route('labor.flow.onboarding',['org'=>$org,'q'=>'Lista','page'=>999]))->assertRedirect(route('labor.flow.onboarding',['org'=>$org,'q'=>'Lista','page'=>3]));
  $this->assertSame(['Lista Ficticia 21','Lista Ficticia 22','Lista Ficticia 23'],$listing->viewData('users')->pluck('name')->all());
  $this->get(route('labor.flow.access.user',[$org,$u->id]))->assertOk()->assertSee($u->name)->assertSee('concesiones individuales');$this->get(route('labor.flow.access.user',[$this->employerB->id,$u->id]))->assertForbidden();
 }
 public function test_http_review_confirm_and_scoped_revocation_preserve_independent_grants():void{
  $f=$this->fixture();$org=$f['e']->organization_id;$this->ownIdentity($this->dual)->withHeader('Origin','http://localhost');$v=$this->post(route('labor.flow.access.preview',$org),$this->input($f))->assertOk()->assertSee('6 facultades nuevas');$token=$v->viewData('token');
  $this->postJson(route('labor.flow.access.confirm',$org),['review_token'=>$token,'user_id'=>$f['u']->id,'confirm'=>1])->assertOk()->assertJsonPath('confirmed',true);$row=DB::table('labor_authorities')->where('organization_id',$org)->where('user_id',$f['u']->id)->where('capability','terminal.operate')->first();
  $this->postJson(route('labor.flow.access.revoke',[$org,$f['u']->id,$row->id]),[])->assertUnprocessable();$this->postJson(route('labor.flow.access.revoke',[$org,$f['u']->id,$row->id]),['confirm'=>1])->assertOk();$this->assertSame(5,DB::table('labor_authorities')->where('user_id',$f['u']->id)->whereNull('revoked_at')->count());
  $this->postJson(route('labor.flow.access.revoke',[$org,$this->responsible->id,$row->id]),['confirm'=>1])->assertNotFound();
 }
 public function test_common_pagination_default_explicit_and_simple_are_compact_semantic():void{
  $this->assertIsolatedDatabase();$p=new \Illuminate\Pagination\LengthAwarePaginator(range(1,10),35,10,3,['path'=>'http://localhost/list','query'=>['q'=>'Ficticia']]);
  foreach([null,'admin.partials.pagination'] as $view){$html=(string)$p->onEachSide(1)->links($view);$this->assertStringContainsString('admin-pagination',$html);$this->assertStringContainsString('aria-current="page"',$html);$this->assertStringContainsString('q=Ficticia',$html);$this->assertStringNotContainsString('<svg',$html);}
  $simple=new \Illuminate\Pagination\Paginator(range(1,11),10,1,['path'=>'http://localhost/simple']);$html=(string)$simple->links();$this->assertStringContainsString('aria-disabled="true"',$html);$this->assertStringContainsString('rel="next"',$html);
 }

 public function test_expired_review_and_revocation_invalidate_confirmation():void {
  $f=$this->fixture();$org=$f['e']->organization_id;$service=app(AuthorityAccess::class);$v=$service->preview($this->dual,$org,$this->input($f));$this->travel(11)->minutes();$this->denied509(fn()=>$service->confirm($this->dual,$org,$v['token']),409);
  $this->assertSame(0,DB::table('labor_authorities')->where('user_id',$f['u']->id)->count());
 }

 public function test_common_pagination_adds_missing_filters_without_overriding_explicit_tabs():void {
  $this->assertIsolatedDatabase();$this->app->instance('request',\Illuminate\Http\Request::create('http://localhost/list?q=Actual&state=enabled&tab=payments'));
  $p=new \Illuminate\Pagination\LengthAwarePaginator(range(1,10),35,10,2,['path'=>'http://localhost/list','query'=>['q'=>'Ficticia','tab'=>'charges']]);$html=(string)$p->links();$this->assertStringContainsString('q=Ficticia',$html);$this->assertStringContainsString('state=enabled',$html);$this->assertStringContainsString('tab=charges',$html);$this->assertStringNotContainsString('tab=payments',$html);
 }
}
