<?php
namespace Tests\Feature;
use App\Attendance\{LaborSetup,LaborTimezones,LaborCenters,LaborAuthorities};
use App\Attendance\Schedules\{ScheduleDefinition,LaborSchedules};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreatesSchedules509;
use Tests\TestCase;
class LaborConfigurationUxTest extends TestCase {
 use RefreshDatabase,CreatesSchedules509;
 public function test_setup_is_read_only_and_distinguishes_recommendations():void {
  $f=$this->schedulesFixture();$org=$f['e']->organization_id;$queries=[];DB::listen(function($q)use(&$queries){$queries[]=$q->sql;});
  $s=app(LaborSetup::class)->summary($this->responsible,$org);$steps=collect($s['steps'])->keyBy('key');
  $this->assertFalse($steps['schedules']['done']);$this->assertSame('Recomendado',$steps['schedules']['kind']);$this->assertTrue($steps['workers']['done']);$this->assertTrue($steps['assignments']['done']);$this->assertFalse($steps['privacy']['done']);$this->assertFalse($s['complete']);
  $this->assertFalse(collect($queries)->contains(fn($sql)=>preg_match('/^\s*(insert|update|delete|alter|create)\b/i',$sql)));
  $this->assertSame('applied',$this->mark509($f,'entry')->result);
 }
 public function test_setup_recalculates_after_revocation_without_changing_marking_policy():void {
  $f=$this->schedulesFixture();$org=$f['e']->organization_id;
  app(LaborCenters::class)->revokeAssignment($this->responsible,$org,$f['assignment']);
  $s=app(LaborSetup::class)->summary($this->responsible,$org);$this->assertFalse(collect($s['steps'])->firstWhere('key','assignments')['done']);$this->assertFalse($s['people'][0]['center']);
 }
 public function test_setup_does_not_disclose_workers_to_a_personal_account_or_another_organization():void {
  $f=$this->schedulesFixture();$s=app(LaborSetup::class)->summary($f['u'],$f['e']->organization_id);$this->assertSame([],$s['people']);$this->assertSame([],$s['centers']);$this->assertNull(collect($s['steps'])->firstWhere('key','workers')['done']);
  $s=app(LaborSetup::class)->summary($this->responsible,$this->employerB->id);$this->assertSame([],$s['centers']);$this->assertSame([],$s['people']);
 }
 public function test_privacy_is_direct_and_requires_the_existing_employer_authority():void {
  $f=$this->schedulesFixture();$org=$f['e']->organization_id;$this->ownIdentity($this->responsible);
  $this->get(route('labor.flow.privacy.directory',$org))->assertOk()->assertSee('Administrar aviso')->assertSee('id="admin-sidebar"',false);
  $this->get(route('labor.flow.privacy.manage',[$org,$f['employer']->id]))->assertOk()->assertSee('data-labor-privacy',false)->assertSee('data-privacy-generator-modal',false);
  $this->ownIdentity($f['u'])->get(route('labor.flow.privacy.directory',$org))->assertForbidden();
 }
 public function test_management_and_personal_layouts_remain_separate_and_status_is_not_duplicated():void {
  $f=$this->schedulesFixture();$org=$f['e']->organization_id;$this->ownIdentity($this->responsible);
  foreach([route('labor.schedules.index',$org),route('labor.flow.centers',$org),route('labor.flow.binding.queue',$org)] as $url){$response=$this->withSession(['status'=>'MensajeUnicoUX'])->get($url)->assertOk()->assertSee('id="admin-sidebar"',false)->assertDontSee('id="employee-mobile-menu"',false);$this->assertSame(1,substr_count($response->getContent(),'MensajeUnicoUX'));}
  $this->ownIdentity($f['u'])->get(route('labor.schedules.own',$org))->assertOk()->assertSee('id="employee-mobile-menu"',false)->assertDontSee('id="admin-sidebar"',false);
 }
 public function test_json_review_keeps_server_seal_and_save_without_assignment_is_available():void {
  $f=$this->schedulesFixture();$org=$f['e']->organization_id;$d=$this->command509($f,['employment_ids'=>[]]);$payload=ScheduleDefinition::json($d);$this->ownIdentity($this->responsible)->withHeader('Origin','http://localhost');
  $res=$this->postJson(route('labor.schedules.preview',$org),['payload'=>$payload])->assertOk();$html=$res->json('html');$this->assertStringContainsString('No es un borrador',$html);preg_match('/name="preview" value="([^"]+)"/',$html,$match);$seal=html_entity_decode($match[1],ENT_QUOTES);
  $this->post(route('labor.schedules.save',$org),['payload'=>$payload,'preview'=>$seal])->assertRedirect();$this->assertSame(1,DB::table('labor_schedule_versions')->whereNotNull('sealed_at')->count());$this->assertSame(0,DB::table('labor_schedule_assignments')->count());
 }
 public function test_zone_catalog_validates_new_choices_and_preserves_existing_non_mexican_zone():void {
  $f=$this->schedulesFixture();$org=$f['e']->organization_id;$this->assertSame('Ciudad de México (centro)',LaborTimezones::mexico()['America/Mexico_City']);$this->ownIdentity($this->responsible)->withHeader('Origin','http://localhost');
  $d=$this->command509($f,['employment_ids'=>[]]);$d['definition']['calendar_timezone']='Europe/Paris';$this->postJson(route('labor.schedules.preview',$org),['payload'=>ScheduleDefinition::json($d)])->assertUnprocessable()->assertJsonValidationErrors('schedule');
  DB::table('employments')->where('id',$f['period']->id)->update(['calendar_timezone'=>'America/New_York']);$d['definition']['calendar_timezone']='America/New_York';$this->postJson(route('labor.schedules.preview',$org),['payload'=>ScheduleDefinition::json($d)])->assertOk();$this->assertArrayHasKey('America/New_York',LaborTimezones::options('America/New_York'));
 }
 public function test_night_is_explicit_and_preview_still_rechecks_permission_and_concurrency():void {
  $f=$this->schedulesFixture();$org=$f['e']->organization_id;$d=$this->command509($f,['employment_ids'=>[],'definition'=>$this->definition509('fixed',true)]);$this->ownIdentity($this->responsible)->withHeader('Origin','http://localhost');
  $this->postJson(route('labor.schedules.preview',$org),['payload'=>ScheduleDefinition::json($d)])->assertOk();foreach($d['definition']['days'] as &$day)$day['end_offset']=0;unset($day);$this->postJson(route('labor.schedules.preview',$org),['payload'=>ScheduleDefinition::json($d)])->assertUnprocessable();
  DB::table('labor_authorities')->where('organization_id',$org)->where('user_id',$this->responsible->id)->where('capability','schedules.manage')->update(['revoked_at'=>now(),'revoked_by'=>$this->dual->id]);$this->postJson(route('labor.schedules.preview',$org),['payload'=>ScheduleDefinition::json($this->command509($f,['employment_ids'=>[]]))])->assertForbidden();
 }
 public function test_required_geolocation_reflects_missing_valid_and_outdated_fences():void {
  $f=$this->schedulesFixture();$org=$f['e']->organization_id;config(['attendance.geolocation_enabled'=>true]);
  foreach(['geo.policy','geo.configure'] as $cap)app(LaborAuthorities::class)->grant($this->dual,$org,['user_id'=>$this->responsible->id,'capability'=>$cap,'expires_at'=>now()->addDay()->toIso8601String(),'verified_reference'=>'Revisión geográfica ficticia']);
  $g=app(\App\Attendance\LaborGeolocation::class);$input=['mode'=>'required','min_radius'=>5,'max_radius'=>200,'max_accuracy'=>50,'max_age'=>60,'timeout_seconds'=>10];$policy=$g->configure($this->responsible,$org,$input);
  $geo=fn()=>collect(app(LaborSetup::class)->summary($this->responsible,$org)['steps'])->firstWhere('key','geo');
  $this->assertFalse($geo()['done']);$this->assertSame('Exigida por política',$geo()['kind']);
  $g->fence($this->responsible,$org,['policy_id'=>$policy,'center_id'=>$f['center'],'latitude'=>19.4,'longitude'=>-99.1,'radius'=>100]);$this->assertTrue($geo()['done']);
  $g->configure($this->responsible,$org,array_replace($input,['min_radius'=>150]));$this->assertFalse($geo()['done']);
  $g->configure($this->responsible,$org,array_replace($input,['mode'=>'off']));$this->assertTrue($geo()['done']);$this->assertSame('Condicional',$geo()['kind']);
 }
 public function test_existing_draft_timezone_is_preserved_and_sealed_schedule_updates_setup():void {
  $f=$this->schedulesFixture();$org=$f['e']->organization_id;$d=$this->command509($f,['action'=>'draft','employment_ids'=>[]]);$d['definition']['calendar_timezone']='America/New_York';$this->save509($f,$d);LaborTimezones::validateSelection($org,'America/New_York');
  $status=fn()=>collect(app(LaborSetup::class)->summary($this->responsible,$org)['steps'])->firstWhere('key','schedules')['done'];$this->assertFalse($status());
  $this->save509($f,$this->command509($f,['employment_ids'=>[]]));$this->assertTrue($status());
 }
}
