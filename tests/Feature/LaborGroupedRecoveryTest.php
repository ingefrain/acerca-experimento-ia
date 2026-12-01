<?php
namespace Tests\Feature;
use App\Attendance\{LaborAttendance,LaborTerminals,LaborAuthorities};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB,Hash};
use Tests\Concerns\{CreatesSchedules509,CreatesTerminals508};
use Tests\TestCase;
class LaborGroupedRecoveryTest extends TestCase {
 use RefreshDatabase,CreatesSchedules509,CreatesTerminals508;
 public function test_recovery_preserves_assisted_authorship_context_and_open_break():void {
  $f=$this->schedulesFixture();$org=$f['e']->organization_id;$this->save509($f,$this->command509($f));config(['attendance.terminals_enabled'=>true]);
  foreach(LaborTerminals::CAPS as $cap)app(LaborAuthorities::class)->grant($this->dual,$org,['user_id'=>$this->responsible->id,'capability'=>$cap,'expires_at'=>now()->addDay()->toIso8601String(),'verified_reference'=>'Recuperacion ficticia']);
  $f['terminal']=app(LaborTerminals::class)->activate($this->responsible,$org,['point_id'=>$f['point'],'label'=>'Recuperacion ficticia','mode'=>'portable','challenge_seconds'=>30]);
  $this->at509('08:00');$ctx=app(LaborTerminals::class)->assist($this->responsible,$org,$f['terminal']['id'],$f['period']->id,'Sin telefono ficticio');$data=$this->terminalData($ctx);$entry=$this->terminalMark($f,$data);$this->mark509($f,'break_start');
  $contexts=DB::table('labor_attendance_schedule_contexts')->get()->toJson();$captures=DB::table('labor_terminal_captures')->get()->toJson();
  config(['attendance.schedules_enabled'=>false,'attendance.geolocation_enabled'=>false,'attendance.terminals_enabled'=>false]);
  $this->denied509(fn()=>LaborTerminals::authorize($org,$f['terminal']['secret']),404);
  $this->assertSame($entry->id,app(LaborAttendance::class)->receipt($org,$f['credential']['secret'],$data['command_id'])->id);
  $this->assertSame('applied',$this->mark509($f,'break_end')->result);$this->assertSame('applied',$this->mark509($f,'exit')->result);
  $this->assertSame($contexts,DB::table('labor_attendance_schedule_contexts')->get()->toJson());$this->assertSame($captures,DB::table('labor_terminal_captures')->get()->toJson());
  $this->assertSame('assisted',DB::table('labor_terminal_captures')->value('method'));$this->assertSame($this->responsible->id,DB::table('labor_terminal_captures')->value('author_user_id'));
  $this->assertSame('applied',$this->mark509($f,'entry')->result);$this->assertDatabaseCount('labor_attendance_schedule_contexts',1);
 }
 public function test_previously_authorized_kiosk_can_exit_with_new_features_disabled():void {
  $f=$this->terminalFixtures();$org=$f['e']->organization_id;config(['attendance.schedules_enabled'=>false,'attendance.geolocation_enabled'=>false,'attendance.terminals_enabled'=>false]);
  $this->responsible->forceFill(['password'=>Hash::make('RecoveryFixture2026!')])->save();
  $this->withCookie('acerca_labor_kiosk',$org.':'.$f['terminal']['secret'])->withHeader('Origin','http://localhost');
  $this->post(route('labor.flow.terminal.exit.confirm',$org,false),['current_password'=>'RecoveryFixture2026!'])->assertRedirect(route('login'))->assertCookieExpired('acerca_labor_kiosk');
  $this->assertNotNull(DB::table('labor_terminals')->where('id',$f['terminal']['id'])->value('revoked_at'));
 }
}
