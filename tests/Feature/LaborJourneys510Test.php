<?php
namespace Tests\Feature;
use App\Attendance\{LaborAuthorities,LaborControl,LaborGeolocation,LaborCenters,LaborTerminals,LaborAttendance};
use App\Attendance\Journeys\{JourneyCalculator,JourneyAlgorithm,JourneyAccess};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concerns\CreatesJourneys510;
use Tests\TestCase;
class LaborJourneys510Test extends TestCase {
 use RefreshDatabase,CreatesJourneys510;
 public function test_glop_fixed_break_records_actual_duration_and_return_difference():void {
  $f=$this->journeyFixture('fixed');$this->cycle510($f,[['08:00','entry'],['14:10','break_start'],['16:05','break_end'],['18:00','exit']]);$ids=$this->calculate510($f);$day=$this->output510($ids);$ep=$this->output510($ids,array_key_first($ids));
  $this->assertSame('complete',$day['status']);$this->assertSame(36000,$day['elapsed_seconds']);$this->assertSame(6900,$day['closed_break_seconds']);$this->assertSame(29100,$day['net_seconds']);$this->assertSame(300,$ep['fixed_break_differences'][0]['return_difference_seconds']);$this->assertSame(3600,$day['outside_seconds']);$this->assertNull($day['recognition']);
 }
 public function test_flexible_bag_is_shared_between_multiple_episodes():void {
  $f=$this->journeyFixture();$this->cycle510($f,[['08:00','entry'],['10:00','break_start'],['10:20','break_end'],['12:00','exit'],['13:00','entry'],['14:00','break_start'],['14:50','break_end'],['17:00','exit']]);$d=$this->output510($this->calculate510($f));
  $this->assertSame(2,$d['episode_count']);$this->assertSame(4200,$d['closed_break_seconds']);$this->assertEquals(600,$d['balance']['excess_seconds']);$this->assertEquals(0,$d['balance']['remaining_seconds']);$this->assertSame(28800,$d['elapsed_seconds']);$this->assertContains('break_budget_excess',array_column($d['findings'],'code'));
 }
 public function test_no_programmed_break_preserves_real_break_without_budget():void {
  $f=$this->journeyFixture('none');$this->cycle510($f,[['08:00','entry'],['12:00','break_start'],['12:15','break_end'],['17:00','exit']]);$d=$this->output510($this->calculate510($f));$this->assertSame(900,$d['closed_break_seconds']);$this->assertNull($d['balance']['remaining_seconds']);$this->assertSame(31500,$d['net_seconds']);
 }
 public function test_night_keeps_date_and_late_exit_does_not_split_episode():void {
  $f=$this->journeyFixture('flexible',true);$this->cycle510($f,[['22:00','entry'],['2026-12-02 02:00','break_start'],['2026-12-02 02:30','break_end'],['2026-12-02 09:00','exit']]);$ids=$this->calculate510($f);$d=$this->output510($ids);$this->assertArrayNotHasKey('day:2026-12-02',$ids);$this->assertSame(39600,$d['elapsed_seconds']);$this->assertSame(10800,$d['outside_seconds']);$this->assertSame(1,$d['episode_count']);
 }
 public function test_open_day_has_no_definitive_totals_or_clock_versions():void {
  $f=$this->journeyFixture();$this->cycle510($f,[['08:00','entry'],['12:00','break_start']]);$a=$this->calculate510($f);$this->at509('2026-12-02 14:00');$b=$this->calculate510($f);$this->assertSame($a,$b);$d=$this->output510($b);$ep=$this->output510($b,array_key_first($b));$this->assertSame('incomplete',$d['status']);$this->assertNull($d['elapsed_seconds']);$this->assertNull($d['net_seconds']);$this->assertNull($d['balance']['remaining_seconds']);$this->assertContains('missing_break_end',array_column($d['findings'],'code'));$estimate=app(JourneyAlgorithm::class)->estimate($ep,\Carbon\CarbonImmutable::now('UTC'));$this->assertSame(108000,$estimate['estimated_elapsed_seconds']);$this->assertSame(93600,$estimate['estimated_break_seconds']);$this->assertNotNull(DB::table('labor_attendance_streams')->value('open_command_id'));
 }
 public function test_missing_entry_is_a_pending_declaration_not_confirmed_time():void {
  $f=$this->journeyFixture();$this->at509('17:00');$this->assertSame('pending_review',$this->mark509($f,'exit')->result);$d=$this->output510($this->calculate510($f));$this->assertSame('incomplete',$d['status']);$this->assertNull($d['net_seconds']);$this->assertContains('pending_exit_without_entry',array_column($d['findings'],'code'));$this->assertNull(DB::table('labor_attendance_streams')->value('open_command_id'));
 }
 public function test_legacy_context_is_not_reconstructed_from_current_schedule():void {
  $f=$this->journeyFixture();config(['attendance.schedules_enabled'=>false]);$this->cycle510($f,[['08:00','entry'],['17:00','exit']]);config(['attendance.schedules_enabled'=>true]);$d=$this->output510($this->calculate510($f));$this->assertSame(32400,$d['elapsed_seconds']);$this->assertNull($d['outside_seconds']);$this->assertNull($d['balance']['remaining_seconds']);$this->assertContains('schedule_legacy',array_column($d['findings'],'code'));
 }
 public function test_idempotence_reproduction_and_new_version_keep_original_receipts():void {
  $f=$this->journeyFixture();$this->cycle510($f,[['08:00','entry']]);$original=DB::table('labor_attendance_commands')->get()->toJson();$stream=DB::table('labor_attendance_streams')->get()->toJson();$a=$this->calculate510($f);$this->assertSame($a,$this->calculate510($f));$this->assertSame($original,DB::table('labor_attendance_commands')->get()->toJson());$this->assertSame($stream,DB::table('labor_attendance_streams')->get()->toJson());$first=DB::table('labor_journey_result_versions')->where('id',$a['day:2026-12-01'])->first();$this->assertTrue(app(JourneyCalculator::class)->reproduce($first));
  $this->at509('17:00');$this->mark509($f,'exit');$b=$this->calculate510($f);$this->assertNotSame($a,$b);$this->assertSame($first->output_json,DB::table('labor_journey_result_versions')->where('id',$first->id)->value('output_json'));foreach(DB::table('labor_journey_result_versions')->get() as $v)$this->assertTrue(app(JourneyCalculator::class)->reproduce($v));$this->assertDatabaseCount('labor_calculation_policy_versions',1);$this->assertDatabaseCount('labor_journey_result_versions',4);
 }
 public function test_exact_tolerance_is_inclusive_and_next_second_is_outside():void {
  $f=$this->journeyFixture();$def=$this->definition509();$def['tolerance_mode']='own';$def['entry_tolerance']=5;$def['exit_tolerance']=5;$this->save509($f,$this->command509($f,['definition'=>$def]));$this->cycle510($f,[['08:05:00','entry'],['17:05:01','exit']]);$ids=$this->calculate510($f);$ep=$this->output510($ids,array_key_first($ids));$this->assertTrue($ep['entry_within_tolerance']);$this->assertFalse($ep['exit_within_tolerance']);$this->assertSame(300,$ep['entry_difference_seconds']);$this->assertSame(301,$ep['exit_difference_seconds']);$this->assertSame(32401,$ep['elapsed_seconds']);
 }
 public function test_indeterminate_calendar_has_time_but_no_guessed_budget():void {
  $f=$this->journeyFixture();DB::table('employments')->where('id',$f['period']->id)->update(['calendar_timezone'=>'America/New_York']);$f['period']=DB::table('employments')->find($f['period']->id);$this->cycle510($f,[['08:00','entry'],['17:00','exit']]);$d=$this->output510($this->calculate510($f));$this->assertNull($d['balance']['remaining_seconds']);$this->assertNull($d['outside_seconds']);$this->assertSame(32400,$d['elapsed_seconds']);
 }
 public function test_geographic_review_never_silently_adds_an_entry():void {
  $f=$this->journeyFixture();config(['attendance.geolocation_enabled'=>true]);foreach(LaborGeolocation::CAPS as $cap)app(LaborAuthorities::class)->grant($this->dual,$f['e']->organization_id,['user_id'=>$this->responsible->id,'capability'=>$cap,'expires_at'=>now()->addDay()->toIso8601String(),'verified_reference'=>'Geografía ficticia 5.10']);app(LaborGeolocation::class)->configure($this->responsible,$f['e']->organization_id,['mode'=>'required','min_radius'=>20,'max_radius'=>500,'max_accuracy'=>50,'max_age'=>60,'timeout_seconds'=>10]);$this->assertSame('pending_review',$this->mark509($f,'entry')->result);$d=$this->output510($this->calculate510($f));$this->assertNull($d['elapsed_seconds']);$this->assertContains('pending_geographic_review',array_column($d['findings'],'code'));
 }
 public function test_no_commercial_authority_and_cross_organization_access():void {
  $f=$this->journeyFixture();$this->mark509($f,'entry');$this->denied509(fn()=>app(JourneyCalculator::class)->calculate($this->dual,$f['e']->organization_id,$f['period']->id),403);$this->denied509(fn()=>app(JourneyCalculator::class)->calculate($this->responsible,$this->employerB->id,$f['period']->id),404);
  $a=DB::table('labor_authorities')->where('capability','journeys.calculate')->first();app(LaborAuthorities::class)->revoke($this->dual,$f['e']->organization_id,$a->id);$this->denied509(fn()=>$this->calculate510($f),403);
 }
 public function test_center_scoped_resident_cannot_receive_complete_journey_capability():void {
  $f=$this->journeyFixture();$this->denied509(fn()=>app(LaborAuthorities::class)->grant($this->dual,$f['e']->organization_id,['user_id'=>$f['u']->id,'capability'=>'journeys.view','employer_entity_id'=>$f['employer']->id,'center_id'=>$f['center'],'expires_at'=>now()->addDay()->toIso8601String(),'verified_reference'=>'Residente de obra ficticio']),422);$this->assertFalse(JourneyAccess::allows($f['u'],$f['e']->organization_id,'journeys.view',$f['period']));
 }
 public function test_disabled_flag_hides_routes_even_with_authority():void {
  $f=$this->journeyFixture();config(['attendance.journeys_enabled'=>false]);$this->ownIdentity($this->responsible)->get(route('labor.journeys.index',$f['e']->organization_id))->assertNotFound();$this->denied509(fn()=>$this->calculate510($f),404);
 }
 public function test_personal_authorization_and_team_views_are_separate():void {
  $f=$this->journeyFixture();$this->cycle510($f,[['08:00','entry'],['17:00','exit']]);$ids=$this->calculate510($f);$org=$f['e']->organization_id;$id=$ids['day:2026-12-01'];
  $this->ownIdentity($f['u'])->get(route('labor.journeys.own',$org))->assertOk()->assertSee('Mis jornadas');$this->get(route('labor.journeys.own.show',[$org,$id]))->assertOk()->assertSee('Tiempo reconocido: todavía no disponible.')->assertSee('Episodio 1');$this->get(route('labor.journeys.index',$org))->assertForbidden();
  $this->ownIdentity($this->responsible)->get(route('labor.journeys.show',[$org,$id]))->assertOk()->assertSee('Reproducción verificada');$this->get(route('labor.journeys.own.show',[$org,$id]))->assertForbidden();$this->get(route('labor.journeys.show',[$this->employerB->id,$id]))->assertNotFound();
 }
 public function test_http_calculation_requires_origin_and_is_idempotent():void {
  $f=$this->journeyFixture();$this->mark509($f,'entry');$this->ownIdentity($this->responsible);$url=route('labor.journeys.calculate',$f['e']->organization_id);$this->post($url,['employment'=>$f['period']->id])->assertForbidden();$this->withHeader('Origin','http://localhost')->post($url,['employment'=>$f['period']->id])->assertRedirect();$this->post($url,['employment'=>$f['period']->id])->assertRedirect();$this->assertDatabaseCount('labor_journey_result_versions',2);
 }
 public function test_result_inputs_policy_and_findings_are_immutable_in_database():void {
  $f=$this->journeyFixture();$this->mark509($f,'entry');$ids=$this->calculate510($f);foreach(['labor_journey_result_versions','labor_calculation_policy_versions','labor_journey_result_inputs','labor_journey_findings'] as $t){$this->denied509(fn()=>DB::table($t)->delete());$this->denied509(fn()=>DB::table($t)->update(['id'=>999]));}
  $input=(array)DB::table('labor_journey_result_inputs')->first();unset($input['id']);$this->denied509(fn()=>DB::table('labor_journey_result_inputs')->insert($input));$this->assertDatabaseCount('labor_attendance_commands',1);
 }

 public function test_early_night_entry_keeps_plan_and_new_morning_entry_is_not_previous_shift():void {
  $f=$this->journeyFixture('flexible',true);$this->cycle510($f,[['20:00','entry'],['2026-12-02 06:00','exit'],['2026-12-02 08:00','entry'],['2026-12-02 09:00','exit']]);$ids=$this->calculate510($f);$this->assertSame(7200,$this->output510($ids)['outside_seconds']);$d=$this->output510($ids,'day:2026-12-02');$this->assertSame(3600,$d['outside_seconds']);$this->assertSame('2026-12-02',$d['operational_date']);
 }
 public function test_transfer_keeps_episode_and_historical_center_and_authorship():void {
  $f=$this->journeyFixture();$this->at509('08:00');$this->mark509($f,'entry');$service=app(LaborCenters::class);$center=$service->create($this->responsible,$f['e']->organization_id,['employer_entity_id'=>$f['employer']->id,'kind'=>'work','name'=>'Segunda obra ficticia']);$point=$service->point($this->responsible,$f['e']->organization_id,$center,'Puerta sur');$plate=$service->plate($this->responsible,$f['e']->organization_id,$point);$service->assign($this->responsible,$f['e']->organization_id,$f['period']->id,$center,'2025-01-01');$f['plate']=$plate;$this->cycle510($f,[['12:00','break_start'],['12:20','break_end'],['17:00','exit']]);$ids=$this->calculate510($f);$ep=$this->output510($ids,array_key_first($ids));$this->assertSame(2,count(array_unique(array_column($ep['timeline'],'center'))));$this->assertSame(1,$this->output510($ids)['episode_count']);$this->assertSame(1200,$ep['closed_break_seconds']);
 }
 public function test_pin_and_assisted_share_calculation_without_claiming_personal_acceptance():void {
  $f=$this->journeyFixture();$org=$f['e']->organization_id;config(['attendance.terminals_enabled'=>true]);foreach(LaborTerminals::CAPS as $cap)app(LaborAuthorities::class)->grant($this->dual,$org,['user_id'=>$this->responsible->id,'capability'=>$cap,'expires_at'=>now()->addDay()->toIso8601String(),'verified_reference'=>'Terminal ficticia 5.10']);$t=app(LaborTerminals::class)->activate($this->responsible,$org,['point_id'=>$f['point'],'label'=>'Horizonte ficticia','mode'=>'kiosk','challenge_seconds'=>30]);app(LaborTerminals::class)->pin($this->responsible,$org,$f['period']->id,'246810');$number=DB::table('employee_access_identifiers')->where('id',$f['e']->identifier_id)->value('employee_number');
  $this->at509('08:00');$c=app(LaborTerminals::class)->identify($org,$t['secret'],['number'=>$number,'pin'=>'246810'],'127.0.0.1');$data=\Illuminate\Support\Arr::only($c,['capture_context','context','employment_id','plate','plate_assignment_id'])+['command_id'=>(string)Str::uuid(),'kind'=>'entry'];$this->assertSame('applied',app(LaborAttendance::class)->terminalMark($org,$t['secret'],$data)->result);
  $this->at509('12:00');$this->mark509($f,'break_start');$this->at509('12:15');$this->mark509($f,'break_end');
  $this->at509('13:00');$t=app(LaborTerminals::class)->activate($this->responsible,$org,['point_id'=>$f['point'],'label'=>'Responsable ficticio','mode'=>'portable','challenge_seconds'=>30]);$c=app(LaborTerminals::class)->assist($this->responsible,$org,$t['id'],$f['period']->id,'Salida asistida ficticia');$data=\Illuminate\Support\Arr::only($c,['capture_context','context','employment_id','plate','plate_assignment_id'])+['command_id'=>(string)Str::uuid(),'kind'=>'exit'];$this->assertSame('applied',app(LaborAttendance::class)->terminalMark($org,$t['secret'],$data)->result);
  $ids=$this->calculate510($f);$ep=$this->output510($ids,array_key_first($ids));$this->assertSame(['pin','personal','personal','assisted'],array_column($ep['timeline'],'method'));$this->assertSame($this->responsible->id,$ep['timeline'][3]['actor_id']);$this->assertNull($ep['recognition']);
 }
 public function test_other_employee_cannot_read_result_and_revocation_preserves_other_accesses():void {
  $f=$this->journeyFixture();$this->mark509($f,'entry');$ids=$this->calculate510($f);$u=$this->newIdentity(username:'otra.persona');$identifier=DB::table('employee_access_identifiers')->where('organization_id',$f['e']->organization_id)->where('user_id',$u->id)->first();$e=$this->person($identifier->id);$grant=DB::table('employee_access_grants')->where('organization_id',$e->organization_id)->where('user_id',$u->id)->first();$proposal=$this->cmd('account.propose',['revision'=>$e->revision,'identifier_revision'=>$identifier->revision,'grant_revision'=>$grant->revision,'verification_method'=>'in_person'],$e->id);$link=DB::table('employee_account_links')->find($proposal[0]['subject']);$this->cmd('own.accept',['revision'=>$link->revision,'current_password'=>'IdentityPassword2026'],$link->id,actor:$u);
  $this->ownIdentity($u)->get(route('labor.journeys.own.show',[$f['e']->organization_id,$ids['day:2026-12-01']]))->assertNotFound();$this->ownIdentity($f['u']);DB::table('employee_access_grants')->where('user_id',$f['u']->id)->update(['status'=>'security_revoked']);$this->get(route('labor.journeys.own',$f['e']->organization_id))->assertForbidden();$this->assertTrue($f['u']->fresh()->is_active);
 }
 public function test_sealing_requires_all_inputs_and_findings_and_scoped_foreign_keys():void {
  $f=$this->journeyFixture();$this->mark509($f,'entry');$this->calculate510($f);$row=(array)DB::table('labor_journey_result_versions')->first();unset($row['id']);$row['version']=99;$row['input_digest']=str_repeat('a',64);$row['sealed_at']=null;$id=DB::table('labor_journey_result_versions')->insertGetId($row);$this->denied509(fn()=>DB::table('labor_journey_result_versions')->where('id',$id)->update(['sealed_at'=>now()]));$row['organization_id']=$this->employerB->id;$this->denied509(fn()=>DB::table('labor_journey_result_versions')->insert($row));
 }

 public function test_glop_exact_approved_window_and_current_day_result_not_stale_from_other_day():void {
  $f=$this->journeyFixture('fixed');$def=$this->definition509('fixed');foreach($def['days'] as &$day)$day['end_minute']=1080;unset($day);$this->save509($f,$this->command509($f,['definition'=>$def]));$this->cycle510($f,[['08:00','entry'],['14:10','break_start'],['16:05','break_end'],['18:00','exit']]);$ids=$this->calculate510($f);$this->assertSame(0,$this->output510($ids)['outside_seconds']);$this->assertSame(29100,$this->output510($ids)['net_seconds']);$this->at509('2026-12-02 08:00');$this->mark509($f,'entry');$this->ownIdentity($f['u'])->get(route('labor.journeys.own.show',[$f['e']->organization_id,$ids['day:2026-12-01']]))->assertOk()->assertDontSee('Existen hechos posteriores a esta versión.');
 }
 public function test_negative_difference_uses_readable_sign():void {$this->assertSame('−1 h 00 min 00 s',\App\Attendance\Journeys\JourneyPresentation::duration(-3600));}

 public function test_replay_detects_changed_output_or_unrecognized_policy_without_mutating_evidence():void {
  $f=$this->journeyFixture();$this->mark509($f,'entry');$ids=$this->calculate510($f);$original=DB::table('labor_journey_result_versions')->where('id',$ids['day:2026-12-01'])->first();$copy=clone $original;$copy->output_json='{}';$this->assertFalse(app(JourneyCalculator::class)->reproduce($copy));$copy=clone $original;$input=json_decode($copy->input_json,true);$input['policy']['clock']='unapproved';$copy->input_json=\App\Attendance\Schedules\ScheduleDefinition::json($input);$copy->input_digest=hash('sha256',$copy->input_json);$this->assertFalse(app(JourneyCalculator::class)->reproduce($copy));$this->assertTrue(app(JourneyCalculator::class)->reproduce($original));
 }
}
