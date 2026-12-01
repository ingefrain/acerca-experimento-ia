<?php
namespace Tests\Feature;
use App\Attendance\Schedules\{LaborSchedules,ScheduleAccess,ScheduleDefinition,ScheduleProjection};
use App\Attendance\{LaborAuthorities,LaborControl,LaborBinding};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concerns\CreatesSchedules509;
use Tests\TestCase;
class LaborSchedules509AdditionalTest extends TestCase {
 use RefreshDatabase,CreatesSchedules509;
 public function test_fixed_late_return_is_not_flexible_budget_excess():void {
  $f=$this->schedulesFixture();$this->save509($f,$this->command509($f,['name'=>'Glop ficticio','definition'=>$this->definition509('fixed')]));$this->at509('08:00');$this->mark509($f,'entry');$this->at509('15:50');$this->mark509($f,'break_start');$this->at509('16:10');$s=$this->summary509($f);$this->assertEquals(1200,$s['total_seconds']);$this->assertEquals(600,$s['fixed_return_late_seconds']);$this->assertEquals(0,$s['fixed_duration_excess']);$this->assertNull($s['excess_seconds']);$this->assertSame('previsto',$s['return_kind']);$this->assertSame('applied',$this->mark509($f,'break_end')->result);
 }
 public function test_early_entry_keeps_same_day_plan():void {
  $f=$this->schedulesFixture();$this->save509($f,$this->command509($f));$this->at509('07:00');$this->mark509($f,'entry');$s=$this->summary509($f);$this->assertSame('outside',$s['resolution']);$this->assertSame('2026-12-01T14:00:00+00:00',$s['planned_start']);$this->assertEquals(3600,$s['remaining_seconds']);
 }
 public function test_indeterminate_programming_keeps_mark_without_available_budget():void {
  $f=$this->schedulesFixture();$this->save509($f,$this->command509($f));
  // A confirmed fixture with a calendar mismatch models historical inconsistent configuration.
  DB::table('employments')->where('id',$f['period']->id)->update(['calendar_timezone'=>'America/New_York']);$f['period']=DB::table('employments')->find($f['period']->id);
  $this->assertSame('applied',$this->mark509($f,'entry')->result);$s=$this->summary509($f);$this->assertSame('indeterminate',$s['resolution']);$this->assertFalse($s['complete']);$this->assertNull($s['remaining_seconds']);$this->assertSame(1,DB::table('labor_attendance_schedule_contexts')->count());
 }
 public function test_none_scheduled_allows_real_break_and_no_budget():void {
  $f=$this->schedulesFixture();$this->save509($f,$this->command509($f,['definition'=>$this->definition509('none')]));$this->mark509($f,'entry');$this->mark509($f,'break_start');$this->at509('06:05');$this->mark509($f,'break_end');$s=$this->summary509($f);$this->assertEquals(300,$s['closed_seconds']);$this->assertNull($s['remaining_seconds']);$this->assertNull($s['excess_seconds']);
 }
 public function test_policy_inheritance_own_override_and_open_context_preserved():void {
  $f=$this->schedulesFixture();$this->save509($f,$this->command509($f,['action'=>'policy','employment_ids'=>[],'valid_from'=>'2026-12-02','entry_tolerance'=>5,'exit_tolerance'=>8]));$this->save509($f,$this->command509($f));$this->at509('2026-12-02 05:00');$this->mark509($f,'entry');$s=$this->summary509($f);$this->assertEquals(5,$s['entry_tolerance']);$this->assertNotNull($s['policy_version_id']);
  $this->save509($f,$this->command509($f,['action'=>'policy','employment_ids'=>[],'valid_from'=>'2026-12-03','entry_tolerance'=>9]));$this->assertEquals(5,$this->summary509($f)['entry_tolerance']);
 }
 public function test_draft_has_no_version_or_assignment_and_stale_edit_rejected():void {
  $f=$this->schedulesFixture();$r=$this->save509($f,$this->command509($f,['action'=>'draft','employment_ids'=>[]]));$this->assertSame(0,DB::table('labor_schedule_versions')->count());$this->assertSame(0,DB::table('labor_schedule_assignments')->count());
  $this->denied509(fn()=>$this->save509($f,$this->command509($f,['template_id'=>$r['template_id'],'expected_revision'=>99])),409);
 }
 public function test_optional_schedule_at_incorporation_is_atomic_and_not_mandatory():void {
  $f=$this->schedulesFixture();$r=$this->save509($f,$this->command509($f,['employment_ids'=>[]]));
  $events=$this->cmd('employee.create',['display_name'=>'Trabajadora ficticia con horario','number_mode'=>'automatic','employer_entity_id'=>$f['employer']->id,'starts_on'=>'2026-12-01','calendar_timezone'=>'America/Mexico_City','schedule_version_id'=>$r['version_id']]);
  $p=DB::table('employments')->where('employee_id',$events[0]['subject'])->first();$a=DB::table('labor_schedule_assignments')->where('employment_id',$p->id)->first();$this->assertSame('2026-12-02',$a->valid_from);$this->assertEquals($r['version_id'],$a->version_id);
  $employee=$this->person();$p2=$this->periodFor($employee,$f['employer']);$this->assertFalse(DB::table('labor_schedule_assignments')->where('employment_id',$p2->id)->exists());
  $before=DB::table('employees')->count();$this->denied509(fn()=>$this->cmd('employee.create',['display_name'=>'No se guardará','number_mode'=>'automatic','employer_entity_id'=>$f['employer']->id,'starts_on'=>'2026-12-01','calendar_timezone'=>'America/Mexico_City','schedule_version_id'=>999999]),404);$this->assertSame($before,DB::table('employees')->count());
 }
 public function test_batch_200_exact_selection_and_unselected_unchanged():void {
  $f=$this->schedulesFixture();$ids=[$f['period']->id];for($i=1;$i<200;$i++){$e=$this->person();$ids[]=$this->periodFor($e,$f['employer'])->id;}$other=$this->periodFor($this->person(),$f['employer']);$r=$this->save509($f,$this->command509($f,['employment_ids'=>$ids]));$this->assertSame(200,$r['assigned']);$this->assertSame(200,DB::table('labor_schedule_assignments')->count());$this->assertFalse(DB::table('labor_schedule_assignments')->where('employment_id',$other->id)->exists());
 }
 public function test_revoked_parent_and_inactive_actor_cannot_confirm():void {
  $f=$this->schedulesFixture();$s=app(LaborSchedules::class);$d=$this->command509($f);$preview=$s->preview($this->responsible,$f['e']->organization_id,$d);$this->responsible->forceFill(['is_active'=>false])->save();$this->denied509(fn()=>$s->execute($this->responsible,$f['e']->organization_id,$d,$preview['token']),403);$this->assertSame(0,DB::table('labor_schedule_changes')->count());
 }
 public function test_incomplete_week_cannot_be_sealed_by_direct_sql():void {
  $f=$this->schedulesFixture();$r=$this->save509($f,$this->command509($f));$v=(array)DB::table('labor_schedule_versions')->first();unset($v['id']);$v['version']=2;$v['sealed_at']=null;$id=DB::table('labor_schedule_versions')->insertGetId($v);$this->denied509(fn()=>DB::table('labor_schedule_versions')->where('id',$id)->update(['sealed_at'=>now()]));$v['version']=3;$v['sealed_at']=now();$this->denied509(fn()=>DB::table('labor_schedule_versions')->insert($v));
 }
 public function test_context_cannot_reference_another_tenant_or_origin_day():void {
  $f=$this->schedulesFixture();$this->save509($f,$this->command509($f));$this->mark509($f,'entry');$c=(array)DB::table('labor_attendance_schedule_contexts')->first();unset($c['id']);$c['organization_id']=$this->employerB->id;$this->denied509(fn()=>DB::table('labor_attendance_schedule_contexts')->insert($c));
 }
 public function test_assignment_view_scoped_to_authorized_employee():void {
  $f=$this->schedulesFixture();$this->save509($f,$this->command509($f));$this->person();app(LaborAuthorities::class)->grant($this->dual,$f['e']->organization_id,['user_id'=>$f['u']->id,'capability'=>'schedules.view','employee_id'=>$f['e']->id,'expires_at'=>now()->addDay()->toIso8601String(),'verified_reference'=>'Consulta ficticia acotada']);$this->assertSame([$f['period']->id],ScheduleAccess::periods($f['u'],$f['e']->organization_id)->pluck('id')->all());$this->ownIdentity($f['u'])->get(route('labor.schedules.index',$f['e']->organization_id))->assertOk()->assertDontSee('data-schedule-form',false);
 }
 public function test_exception_copies_each_base_segment_and_only_changes_selected_fields():void {
  $f=$this->schedulesFixture();$first=$this->save509($f,$this->command509($f));$future=$this->definition509();foreach($future['days'] as &$day){$day['end_minute']=1080;}unset($day);$this->save509($f,$this->command509($f,['definition'=>$future,'valid_from'=>'2026-12-04']));
  $exception=$this->definition509();$exception['days'][2]['start_minute']=540;
  $result=$this->save509($f,$this->command509($f,['action'=>'exception','source_version_id'=>$first['version_id'],'definition'=>$exception,'valid_from'=>'2026-12-02','valid_until'=>'2026-12-06']));
  $this->assertCount(2,$result['version_ids']);$days=DB::table('labor_schedule_days')->whereIn('version_id',$result['version_ids'])->where('weekday',3)->orderBy('version_id')->get();$this->assertSame([540,540],$days->pluck('start_minute')->all());$this->assertSame([1020,1080],$days->pluck('end_minute')->all());
 }
 public function test_management_http_preview_confirm_and_origin_protection():void {
  $f=$this->schedulesFixture();$org=$f['e']->organization_id;$d=$this->command509($f);$payload=ScheduleDefinition::json($d);$this->ownIdentity($this->responsible);
  $this->post(route('labor.schedules.preview',$org),['payload'=>$payload])->assertForbidden();
  $response=$this->withHeader('Origin','http://localhost')->post(route('labor.schedules.preview',$org),['payload'=>$payload])->assertOk()->assertSee('Guardar y asignar');$review=$response->viewData('review');
  $this->post(route('labor.schedules.save',$org),['payload'=>$payload,'preview'=>$review['token']])->assertRedirect(route('labor.schedules.index',$org))->assertSessionHas('status','Horario guardado. Relaciones actualizadas: 1.');
  $this->assertSame(1,DB::table('labor_schedule_assignments')->count());
 }
 public function test_employment_end_limits_future_schedule_without_deleting_history():void {
  $f=$this->schedulesFixture();$this->save509($f,$this->command509($f));$this->cmd('employment.end',['revision'=>1,'ends_on'=>'2026-12-01','end_reason_code'=>'period_end'],$f['period']->id);$f['period']=DB::table('employments')->find($f['period']->id);$this->at509('2026-12-02 08:00');$s=$this->summary509($f);$this->assertSame('employment_inactive',$s['resolution']);$this->assertNull($s['planned_start']);$this->assertSame(1,DB::table('labor_schedule_assignments')->count());
 }
 public function test_parent_revocation_invalidates_delegated_schedule_permission():void {
  $f=$this->schedulesFixture();$saved=$this->save509($f,$this->command509($f,['employment_ids'=>[]]));$org=$f['e']->organization_id;$parent=DB::table('labor_authorities')->where('organization_id',$org)->where('user_id',$this->responsible->id)->where('capability','schedules.assign')->first();
  app(LaborAuthorities::class)->grant($this->responsible,$org,['user_id'=>$f['u']->id,'capability'=>'schedules.assign','parent_id'=>$parent->id,'employee_id'=>$f['e']->id,'expires_at'=>now()->addHours(6)->toIso8601String(),'verified_reference'=>'Delegación ficticia limitada']);
  $d=$this->command509($f,['action'=>'assign','version_id'=>$saved['version_id']]);$s=app(LaborSchedules::class);$preview=$s->preview($f['u'],$org,$d);app(LaborAuthorities::class)->revoke($this->dual,$org,$parent->id);$this->denied509(fn()=>$s->execute($f['u'],$org,$d,$preview['token']),403);$this->assertSame(0,DB::table('labor_schedule_assignments')->count());
 }
 public function test_simultaneous_employments_do_not_inherit_each_others_schedule():void {
  $f=$this->schedulesFixture();$this->save509($f,$this->command509($f));$p=$this->periodFor($f['e'],$this->patron('Segunda patronal ficticia'),'2025-01-01','Dos relaciones independientes');$g=$f;$g['period']=$p;$this->assertSame('unscheduled',$this->summary509($g)['resolution']);$this->assertSame('outside',$this->summary509($f)['resolution']);$this->assertFalse(ScheduleAccess::allows($this->dual,$f['e']->organization_id,'schedules.manage'));
 }
 public function test_short_breaks_are_summed_before_display_rounding():void {
  $f=$this->schedulesFixture();$this->save509($f,$this->command509($f));$this->mark509($f,'entry');$this->mark509($f,'break_start');$this->at509('06:00:20');$this->mark509($f,'break_end');$this->at509('06:01:00');$this->mark509($f,'break_start');$this->at509('06:01:40');$this->mark509($f,'break_end');$this->assertEquals(60,$this->summary509($f)['closed_seconds']);$this->assertEquals(3540,$this->summary509($f)['remaining_seconds']);
 }
}
