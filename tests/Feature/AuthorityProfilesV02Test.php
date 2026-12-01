<?php
namespace Tests\Feature;
use App\Attendance\{AuthorityProfiles,AuthorityExpiry,LaborAuthorities,LaborControl};
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreatesSchedules509;
use Tests\TestCase;
class AuthorityProfilesV02Test extends TestCase {
 use RefreshDatabase,CreatesSchedules509;
 private function profileFixture():array {$f=$this->schedulesFixture();$f['u']->organizations()->syncWithoutDetaching([$f['e']->organization_id=>['role'=>'organization_viewer','is_active'=>true]]);return $f;}
 private function input(array $f,array $extra=[]):array{return array_replace(['profile'=>'resident','user_id'=>$f['u']->id,'employer_entity_id'=>$f['employer']->id,'center_id'=>$f['center'],'expiry_mode'=>'day','expiry_timezone'=>'America/Mexico_City','last_valid_day'=>'2026-12-03','verified_reference'=>'Comprobación ficticia de representación'],$extra);}
 public function test_profiles_have_complete_spanish_labels_and_resident_has_no_resolutive_powers():void {
  $this->assertEqualsCanonicalizing(array_unique(LaborControl::CAPS),array_keys(AuthorityProfiles::labels()));
  foreach(AuthorityProfiles::all() as $p)foreach($p['caps'] as $cap)$this->assertArrayHasKey($cap,AuthorityProfiles::labels());
  $this->assertSame([],array_intersect(AuthorityProfiles::all()['resident']['caps'],['adjustments.resolve','attendance.state.correct','authority.delegate','terminal.offline.recover']));
 }
 public function test_resident_is_atomic_scoped_and_ignores_injected_extra_capabilities():void {
  $f=$this->profileFixture();$org=$f['e']->organization_id;
  $ids=app(AuthorityProfiles::class)->grant($this->dual,$org,$this->input($f,['capabilities'=>['adjustments.resolve']]));$this->assertCount(6,$ids);
  $this->assertNotNull(LaborControl::authority($f['u'],$org,'terminal.operate',$f['employer']->id,$f['center']));
  $this->assertNull(LaborControl::authority($f['u'],$org,'terminal.operate',$f['employer']->id,$f['center']+1));
  $this->assertNull(LaborControl::authority($f['u'],$org,'adjustments.resolve'));
  $this->assertSame('2026-12-04 06:00:00',\Carbon\CarbonImmutable::parse(DB::table('labor_authorities')->where('id',$ids[0])->value('expires_at'),'UTC')->utc()->format('Y-m-d H:i:s'));
  app(LaborAuthorities::class)->revoke($this->dual,$org,$ids[0]);$this->assertNull(LaborControl::authority($f['u'],$org,'terminal.operate',$f['employer']->id,$f['center']));
 }
 public function test_invalid_mixed_scope_rolls_back_all_grants_and_audits():void {
  $f=$this->profileFixture();$n=DB::table('labor_authorities')->count();$events=DB::table('labor_control_events')->count();
  $this->denied509(fn()=>app(AuthorityProfiles::class)->grant($this->dual,$f['e']->organization_id,$this->input($f,['profile'=>'custom','capabilities'=>['terminal.operate','adjustments.resolve']])),422);
  $this->assertDatabaseCount('labor_authorities',$n);$this->assertDatabaseCount('labor_control_events',$events);
 }
 public function test_self_internal_foreign_and_inactive_accounts_are_rejected():void {
  $f=$this->profileFixture();$foreign=User::factory()->create(['is_active'=>true,'activation_pending'=>false]);
  foreach([$this->dual,$foreign] as $u)$this->denied509(fn()=>app(AuthorityProfiles::class)->grant($this->dual,$f['e']->organization_id,$this->input($f,['user_id'=>$u->id])),403);
  $internal=User::factory()->create(['is_active'=>true,'activation_pending'=>false,'is_super_admin'=>true]);$internal->organizations()->attach($f['e']->organization_id,['role'=>'organization_viewer','is_active'=>true]);$this->denied509(fn()=>app(AuthorityProfiles::class)->grant($this->dual,$f['e']->organization_id,$this->input($f,['user_id'=>$internal->id])),403);
  $f['u']->forceFill(['is_active'=>false])->save();$this->denied509(fn()=>app(AuthorityProfiles::class)->grant($this->dual,$f['e']->organization_id,$this->input($f)),403);
 }
 public function test_resident_requires_matching_scope_and_operator_cannot_be_bypassed():void {
  $f=$this->profileFixture();$org=$f['e']->organization_id;
  $this->denied509(fn()=>app(AuthorityProfiles::class)->grant($this->dual,$org,$this->input($f,['center_id'=>null])),422);
  $this->denied509(fn()=>app(AuthorityProfiles::class)->grant($this->dual,$org,$this->input($f,['employer_entity_id'=>999999])),404);
  $this->denied509(fn()=>app(AuthorityProfiles::class)->grant($this->responsible,$org,$this->input($f)),403);
 }
 public function test_day_expiry_handles_timezone_dst_and_legacy_exact_instants():void {
  $f=$this->profileFixture();$org=$f['e']->organization_id;$this->travelTo(\Carbon\Carbon::parse('2026-03-01'));
  $this->assertSame('2026-03-09T07:00:00+00:00',AuthorityExpiry::resolve($org,['expiry_mode'=>'day','expiry_timezone'=>'America/Tijuana','last_valid_day'=>'2026-03-08']));
  $this->assertSame('2026-03-08T08:00:00+00:00',AuthorityExpiry::resolve($org,['expiry_mode'=>'day','expiry_timezone'=>'America/Tijuana','last_valid_day'=>'2026-03-07']));
  $legacy='2026-12-03T12:34:56+00:00';$this->assertSame($legacy,AuthorityExpiry::resolve($org,['expires_at'=>$legacy]));
  $this->assertSame('2026-12-03T18:34:00+00:00',AuthorityExpiry::resolve($org,['expiry_mode'=>'exact','expiry_timezone'=>'America/Mexico_City','exact_expiry'=>'2026-12-03T12:34']));
  $this->denied509(fn()=>AuthorityExpiry::resolve($org,['expiry_mode'=>'exact','expiry_timezone'=>'America/Tijuana','exact_expiry'=>'2026-03-08T02:30']),422);
 }
 public function test_day_today_is_valid_past_and_invalid_dates_rejected():void {
  $f=$this->profileFixture();$d=$this->input($f,['last_valid_day'=>'2026-12-01']);$this->assertSame('2026-12-02T06:00:00+00:00',AuthorityExpiry::resolve($f['e']->organization_id,$d));
  foreach(['2026-11-30','2026-02-30'] as $date)$this->denied509(fn()=>AuthorityExpiry::resolve($f['e']->organization_id,array_replace($d,['last_valid_day'=>$date])),422);
 }
 public function test_profile_http_shows_eligible_names_and_keeps_post_authorization():void {
  $f=$this->profileFixture();$org=$f['e']->organization_id;$this->ownIdentity($this->dual)->withHeader('Origin','http://localhost');
  $this->get(route('labor.flow.onboarding',$org))->assertOk()->assertSee('Responsable laboral')->assertSee('Residente de obra')->assertSee('Último día de vigencia')->assertSee('data-admin-dialog',false)->assertDontSee('name="capability"',false);
  $this->postJson(route('labor.flow.authority.grant',$org),$this->input($f))->assertUnprocessable();
  $this->ownIdentity($f['u'])->get(route('labor.flow.onboarding',$org))->assertForbidden();
 }
 public function test_custom_grants_remain_explicit_and_parent_expiry_is_not_extended():void {
  $f=$this->profileFixture();$org=$f['e']->organization_id;$ids=app(AuthorityProfiles::class)->grant($this->dual,$org,$this->input($f,['profile'=>'custom','center_id'=>null,'capabilities'=>['adjustments.resolve']]));$this->assertCount(1,$ids);
  $parent=DB::table('labor_authorities')->find($f['authorities']['privacy.manage']);$legacy=$parent->expires_at;
  $this->denied509(fn()=>app(LaborAuthorities::class)->grant($this->responsible,$org,['parent_id'=>$parent->id,'user_id'=>$f['u']->id,'capability'=>'privacy.manage','expires_at'=>AuthorityExpiry::resolve($org,$this->input($f)),'verified_reference'=>'Delegación ficticia controlada']),403);
  $this->assertSame($legacy,DB::table('labor_authorities')->find($parent->id)->expires_at);
 }
}
