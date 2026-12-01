<?php
namespace Tests\Feature;
use App\Attendance\Schedules\{LaborSchedules,ScheduleDefinition,ScheduleAccess,ScheduleProjection};
use App\Attendance\{LaborAuthorities,LaborControl,LaborBinding,LaborCenters};
use App\Http\Controllers\LaborBindingController;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concerns\CreatesSchedules509;
use Tests\TestCase;
class LaborSchedules509Test extends TestCase {
 use RefreshDatabase,CreatesSchedules509;
 public function test_h509_01_modalities_and_hidden_fields_are_validated():void {
  foreach(['none','fixed','flexible'] as $mode)$this->assertSame($mode,ScheduleDefinition::normalize($this->definition509($mode))['days'][0]['break_mode']);
  $d=$this->definition509('none');$d['days'][0]['budget_minutes']=60;$this->denied509(fn()=>ScheduleDefinition::normalize($d),422);
  $d=$this->definition509();$d['days'][0]['break_start']=840;$this->denied509(fn()=>ScheduleDefinition::normalize($d),422);
 }
 public function test_h509_02_flexible_and_fixed_consumption_are_distinct():void {
  $f=$this->schedulesFixture();$this->save509($f,$this->command509($f));$this->at509('08:00');$this->mark509($f,'entry');$this->at509('13:00');$this->mark509($f,'break_start');$this->at509('13:20');$this->mark509($f,'break_end');$this->at509('14:00');$this->mark509($f,'break_start');$this->at509('14:30');$s=$this->summary509($f);
  $this->assertEquals(1200,$s['closed_seconds']);$this->assertEquals(1800,$s['open_seconds']);$this->assertEquals(600,$s['remaining_seconds']);$this->assertSame('2026-12-01T20:40:00+00:00',$s['return_at']);
  $this->at509('14:45');$s=$this->summary509($f);$this->assertEquals(300,$s['excess_seconds']);$this->assertSame('applied',$this->mark509($f,'break_end')->result);
 }
 public function test_h509_03_weekdays_day_off_and_invalid_duration():void {
  $d=$this->definition509();$d['days'][6]=['weekday'=>7,'working_day'=>0,'break_mode'=>'none'];$this->assertSame(0,ScheduleDefinition::normalize($d)['days'][6]['working_day']);
  $d['days'][0]['end_minute']=480;$this->denied509(fn()=>ScheduleDefinition::normalize($d),422);
  $d=$this->definition509();foreach($d['days'] as &$day)$day=['weekday'=>$day['weekday'],'working_day'=>0,'break_mode'=>'none'];unset($day);$this->denied509(fn()=>ScheduleDefinition::normalize($d),422);
 }
 public function test_h509_04_night_exit_and_reentry_share_operational_budget():void {
  $f=$this->schedulesFixture();$this->save509($f,$this->command509($f,['definition'=>$this->definition509('flexible',true)]));$this->at509('22:00');$this->mark509($f,'entry');$this->at509('23:00');$this->mark509($f,'break_start');$this->at509('23:20');$this->mark509($f,'break_end');$this->at509('23:50');$this->mark509($f,'exit');$this->at509('2026-12-02 00:10');$this->mark509($f,'entry');$s=$this->summary509($f);$this->assertSame('2026-12-01',$s['operational_date']);$this->assertEquals(2400,$s['remaining_seconds']);$this->assertSame(1,DB::table('labor_attendance_schedule_contexts')->whereColumn('entry_id','origin_entry_id')->count());
 }
 public function test_h509_05_early_same_day_and_outside_previous_night():void {
  $f=$this->schedulesFixture();$this->save509($f,$this->command509($f,['definition'=>$this->definition509('flexible',true)]));$this->at509('2026-12-02 07:00');$this->mark509($f,'entry');$s=$this->summary509($f);$this->assertSame('2026-12-02',$s['operational_date']);$this->assertSame('outside',$s['resolution']);$this->assertSame('2026-12-03T04:00:00+00:00',$s['planned_start']);
 }
 public function test_h509_06_dst_gap_and_fold_are_not_normalized():void {
  $p=app(ScheduleProjection::class);$this->assertNull($p->instant('2026-03-08',150,0,'America/New_York'));$this->assertNull($p->instant('2026-11-01',90,0,'America/New_York'));$this->assertNotNull($p->instant('2026-11-01',210,0,'America/New_York'));
 }
 public function test_h509_07_overlapping_week_and_assignment_boundary_rejected():void {
  $d=$this->definition509('none',true);$d['days'][1]['start_minute']=300;$d['days'][1]['end_minute']=600;$d['days'][1]['end_offset']=0;$this->denied509(fn()=>ScheduleDefinition::normalize($d),422);
  $f=$this->schedulesFixture();$this->save509($f,$this->command509($f,['definition'=>$this->definition509('none',true)]));$d=$this->definition509('none');foreach($d['days'] as &$day)$day['start_minute']=300;unset($day);$this->denied509(fn()=>$this->save509($f,$this->command509($f,['definition'=>$d,'valid_from'=>'2026-12-02'])),422);$this->assertSame(1,DB::table('labor_schedule_versions')->count());
 }
 public function test_h509_08_batch_rejects_invalid_member_atomically_and_limits_size():void {
  $f=$this->schedulesFixture();$this->denied509(fn()=>$this->save509($f,$this->command509($f,['employment_ids'=>[$f['period']->id,999999]])),404);$this->assertSame(0,DB::table('labor_schedule_changes')->count());
  $this->denied509(fn()=>$this->save509($f,$this->command509($f,['employment_ids'=>range(1,201)])),422);
 }
 public function test_h509_09_exception_precedence_cancel_and_history():void {
  $f=$this->schedulesFixture();$this->save509($f,$this->command509($f));$d=$this->command509($f,['action'=>'exception','definition'=>$this->definition509('none'),'valid_from'=>'2026-12-02','valid_until'=>'2026-12-04']);$this->save509($f,$d);
  $p=app(ScheduleProjection::class);$this->assertSame('exception',$p->effective($f['e']->organization_id,$f['period']->id,'2026-12-02')->layer);
  $this->save509($f,$this->command509($f,['action'=>'cancel','valid_from'=>'2026-12-03','valid_until'=>'2026-12-04']));$this->assertSame('base',$p->effective($f['e']->organization_id,$f['period']->id,'2026-12-03')->layer);$this->assertSame(1,DB::table('labor_schedule_assignments')->whereNotNull('superseded_at')->count());
 }
 public function test_h509_10_timezone_and_employment_bounds():void {
  $f=$this->schedulesFixture();$d=$this->definition509();$d['calendar_timezone']='America/New_York';$this->denied509(fn()=>$this->save509($f,$this->command509($f,['definition'=>$d])),422);
  $this->denied509(fn()=>$this->save509($f,$this->command509($f,['valid_from'=>'2026-11-30'])),422);$this->assertSame(0,DB::table('labor_schedule_assignments')->count());
 }
 public function test_h509_11_edit_does_not_reassign_and_archive_preserves_history():void {
  $f=$this->schedulesFixture();$r=$this->save509($f,$this->command509($f));$d=$this->command509($f,['template_id'=>$r['template_id'],'expected_revision'=>1,'employment_ids'=>[],'definition'=>$this->definition509('none')]);$new=$this->save509($f,$d);
  $this->assertNotSame($r['version_id'],$new['version_id']);$this->assertEquals($r['version_id'],DB::table('labor_schedule_assignments')->value('version_id'));
  $this->save509($f,$this->command509($f,['action'=>'archive','template_id'=>$r['template_id'],'expected_revision'=>2,'employment_ids'=>[]]));$this->assertSame(1,DB::table('labor_schedule_assignments')->count());
 }
 public function test_h509_12_multiple_daily_sessions_do_not_reset_budget():void {
  $f=$this->schedulesFixture();$this->save509($f,$this->command509($f));$this->at509('08:00');$this->mark509($f,'entry');$this->at509('10:00');$this->mark509($f,'break_start');$this->at509('10:20');$this->mark509($f,'break_end');$this->mark509($f,'exit');$this->at509('11:00');$this->mark509($f,'entry');$this->assertEquals(2400,$this->summary509($f)['remaining_seconds']);
 }
 public function test_h509_13_transfer_keeps_context_and_consumption():void {
  $f=$this->schedulesFixture();$this->save509($f,$this->command509($f));$this->mark509($f,'entry');$this->mark509($f,'break_start');$org=$f['e']->organization_id;$c=app(LaborCenters::class);$center=$c->create($this->responsible,$org,['employer_entity_id'=>$f['employer']->id,'kind'=>'work','name'=>'Sur ficticia']);$point=$c->point($this->responsible,$org,$center,'Acceso');$plate=$c->plate($this->responsible,$org,$point);$c->assign($this->responsible,$org,$f['period']->id,$center,'2025-01-01');$f['plate']=$plate;$this->at509('06:30');$this->mark509($f,'break_end');$this->assertEquals(1800,$this->summary509($f)['closed_seconds']);$this->assertSame(1,DB::table('labor_attendance_schedule_contexts')->count());
 }
 public function test_h509_14_exhaustion_and_incompatible_events_preserve_facts():void {
  $f=$this->schedulesFixture();$this->save509($f,$this->command509($f));$this->mark509($f,'entry');$this->mark509($f,'break_start');$this->at509('07:01');$this->assertEquals(60,$this->summary509($f)['excess_seconds']);$this->assertSame('pending_review',$this->mark509($f,'exit')->result);$this->assertSame('applied',$this->mark509($f,'break_end')->result);$this->assertSame('applied',$this->mark509($f,'exit')->result);
 }
 public function test_h509_15_seconds_threshold_and_reversed_server_clock():void {
  $f=$this->schedulesFixture();$this->save509($f,$this->command509($f));$this->mark509($f,'entry');$this->mark509($f,'break_start');$this->at509('06:59:59');$this->assertEquals(1,$this->summary509($f)['remaining_seconds']);$this->at509('07:00:00');$this->assertEquals(0,$this->summary509($f)['remaining_seconds']);$this->at509('05:59:59');$this->assertFalse($this->summary509($f)['complete']);$this->assertNull($this->summary509($f)['remaining_seconds']);
 }
 public function test_h509_16_expired_and_stale_previews_rejected():void {
  $f=$this->schedulesFixture();$s=app(LaborSchedules::class);$d=$this->command509($f);$review=$s->preview($this->responsible,$f['e']->organization_id,$d);$this->at509('06:11');$this->denied509(fn()=>$s->execute($this->responsible,$f['e']->organization_id,$d,$review['token']),409);$review=$s->preview($this->responsible,$f['e']->organization_id,$d);$this->save509($f,$this->command509($f,['employment_ids'=>[]]));$this->denied509(fn()=>$s->execute($this->responsible,$f['e']->organization_id,$d,$review['token']),409);
 }
 public function test_h509_17_direct_sql_overlap_rejected():void {
  $f=$this->schedulesFixture();$this->save509($f,$this->command509($f));$a=(array)DB::table('labor_schedule_assignments')->first();unset($a['id']);$this->denied509(fn()=>DB::table('labor_schedule_assignments')->insert($a));$this->assertSame(1,DB::table('labor_schedule_assignments')->count());
 }
 public function test_h509_18_today_assignment_after_entry_is_rejected():void {
  $f=$this->schedulesFixture();$this->mark509($f,'entry');$this->denied509(fn()=>$this->save509($f,$this->command509($f)),409);$this->assertSame(1,DB::table('labor_attendance_schedule_contexts')->count());
 }
 public function test_h509_19_entry_retry_creates_one_context_and_one_origin():void {
  $f=$this->schedulesFixture();$this->save509($f,$this->command509($f));$uuid=(string)Str::uuid();$a=$this->mark509($f,'entry',$uuid);$this->assertSame($a->id,$this->mark509($f,'entry',$uuid)->id);$this->assertSame(1,DB::table('labor_attendance_schedule_contexts')->count());
 }
 public function test_h509_20_lost_management_response_same_uuid_recovers_after_entry():void {
  $f=$this->schedulesFixture();$s=app(LaborSchedules::class);$d=$this->command509($f);$review=$s->preview($this->responsible,$f['e']->organization_id,$d);$r=$s->execute($this->responsible,$f['e']->organization_id,$d,$review['token']);$this->mark509($f,'entry');$this->assertSame($r,$s->execute($this->responsible,$f['e']->organization_id,$d,$review['token']));$d['reason']='Otro cuerpo';$this->denied509(fn()=>$s->execute($this->responsible,$f['e']->organization_id,$d,$review['token']),409);
 }
 public function test_h509_21_cross_organization_version_is_rejected():void {
  $f=$this->schedulesFixture();$r=$this->save509($f,$this->command509($f));$other=$this->person(org:$this->employerB->id);$patron=$this->patron('Glop ficticio',$this->employerB->id);$period=$this->periodFor($other,$patron);$g=$f;$g['e']=$other;$g['period']=$period;DB::table('labor_onboarding_operators')->insert(['organization_id'=>$other->organization_id,'user_id'=>$this->dual->id,'expires_at'=>now()->addDay()]);foreach(ScheduleAccess::CAPS as $cap)app(LaborAuthorities::class)->grant($this->dual,$other->organization_id,['user_id'=>$this->responsible->id,'capability'=>$cap,'expires_at'=>now()->addDay()->toIso8601String(),'verified_reference'=>'Ficticio segundo tenant']);
  $this->denied509(fn()=>$this->save509($g,$this->command509($g,['action'=>'assign','version_id'=>$r['version_id']])),404);
  $second=$this->save509($g,$this->command509($g,['name'=>'Glop ficticio','definition'=>$this->definition509('fixed')]));$this->assertNotSame($r['version_id'],$second['version_id']);$this->assertSame(2,DB::table('labor_schedule_assignments')->count());
 }
 public function test_h509_22_revoked_permission_after_preview_rejected():void {
  $f=$this->schedulesFixture();$s=app(LaborSchedules::class);$d=$this->command509($f);$review=$s->preview($this->responsible,$f['e']->organization_id,$d);$id=DB::table('labor_authorities')->where('capability','schedules.assign')->value('id');app(LaborAuthorities::class)->revoke($this->dual,$f['e']->organization_id,$id);$this->denied509(fn()=>$s->execute($this->responsible,$f['e']->organization_id,$d,$review['token']),403);$this->assertSame(0,DB::table('labor_schedule_changes')->count());
 }
 public function test_h509_23_center_scope_cannot_delegate_global_schedules():void {
  $f=$this->schedulesFixture();$this->denied509(fn()=>app(LaborAuthorities::class)->grant($this->dual,$f['e']->organization_id,['user_id'=>$this->responsible->id,'capability'=>'schedules.assign','center_id'=>$f['center'],'employer_entity_id'=>$f['employer']->id,'expires_at'=>now()->addDay()->toIso8601String(),'verified_reference'=>'No delegar por obra']),422);$this->assertFalse(ScheduleAccess::allows($f['u'],$f['e']->organization_id,'schedules.manage'));
 }
 public function test_h509_24_cookie_only_minimal_state_and_session_own_schedule():void {
  $f=$this->schedulesFixture();$this->save509($f,$this->command509($f));auth()->logout();$this->withCredentials();$before=DB::table('labor_schedule_changes')->count();$this->withCookie(LaborBindingController::cookie($f['e']->organization_id),$f['credential']['secret'])->getJson(route('labor.schedules.state',[$f['e']->organization_id,$f['plate']->public_id]))->assertOk()->assertJsonPath('schedule.resolution','outside');$this->get(route('labor.schedules.own',$f['e']->organization_id))->assertRedirect();$this->assertSame($before,DB::table('labor_schedule_changes')->count());$this->ownIdentity($f['u'])->get(route('labor.schedules.own',$f['e']->organization_id))->assertOk();
 }
 public function test_h509_25_disabled_feature_and_missing_schedule_do_not_block_marks():void {
  $f=$this->schedulesFixture();config(['attendance.schedules_enabled'=>false]);$this->mark509($f,'entry');$this->assertSame(0,DB::table('labor_attendance_schedule_contexts')->count());$this->mark509($f,'exit');config(['attendance.schedules_enabled'=>true]);$this->mark509($f,'entry');$s=$this->summary509($f);$this->assertSame('unscheduled',$s['resolution']);$this->assertFalse($s['complete']);$this->assertNull($s['remaining_seconds']);
 }
 public function test_h509_26_legacy_open_shift_not_backfilled():void {
  $f=$this->schedulesFixture();config(['attendance.schedules_enabled'=>false]);$entry=$this->mark509($f,'entry');$hash=hash('sha256',json_encode($entry));config(['attendance.schedules_enabled'=>true]);$this->assertSame('legacy',$this->summary509($f)['resolution']);$this->assertNull($this->summary509($f)['remaining_seconds']);$this->assertSame($hash,hash('sha256',json_encode(DB::table('labor_attendance_commands')->find($entry->id))));
 }
 public function test_h509_27_sealed_versions_contexts_and_assignments_are_immutable():void {
  $f=$this->schedulesFixture();$r=$this->save509($f,$this->command509($f));$this->mark509($f,'entry');foreach(['labor_schedule_days','labor_schedule_versions','labor_schedule_assignments','labor_schedule_changes','labor_attendance_schedule_contexts'] as $table)$this->denied509(fn()=>DB::table($table)->delete());$this->denied509(fn()=>DB::table('labor_schedule_versions')->where('id',$r['version_id'])->update(['entry_tolerance'=>9]));
 }
 public function test_h509_28_refresh_contract_contains_authoritative_time_and_revision():void {
  $f=$this->schedulesFixture();$this->save509($f,$this->command509($f));$this->mark509($f,'entry');$s=$this->summary509($f);$this->assertSame(1,$s['stream_revision']);$this->assertSame($s['observed_at'],$s['server_now']);$this->assertFalse($s['provisional']);
 }
 public function test_h509_29_views_keep_horizontal_actions_and_conditional_fields():void {
  $f=$this->schedulesFixture();$this->save509($f,$this->command509($f));$this->ownIdentity($this->responsible)->get(route('labor.schedules.index',$f['e']->organization_id))->assertOk()->assertSee('data-mode="fixed"',false)->assertSee('data-mode="flexible"',false)->assertSee('Configuración avanzada');$this->mark509($f,'entry');auth()->logout();$this->withCookie(LaborBindingController::cookie($f['e']->organization_id),$f['credential']['secret'])->get(route('labor.flow.mark.show',[$f['e']->organization_id,$f['plate']->public_id]))->assertOk()->assertSee('data-action-count="2"',false)->assertSee('data-schedule-summary',false)->assertDontSee('name="kind" value="entry"',false);
 }
 public function test_h509_30_late_exit_retains_context_and_original_events():void {
  $f=$this->schedulesFixture();$this->save509($f,$this->command509($f));$this->at509('08:00');$entry=$this->mark509($f,'entry');$this->at509('2026-12-02 05:00');$s=$this->summary509($f);$this->assertSame('2026-12-01',$s['operational_date']);$this->assertSame('applied',$this->mark509($f,'exit')->result);$this->assertSame($entry->receipt_json,DB::table('labor_attendance_commands')->find($entry->id)->receipt_json);
 }
}
