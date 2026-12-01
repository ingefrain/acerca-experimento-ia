<?php
namespace Tests\Feature;
use App\Attendance\{LaborTerminals,LaborAuthorities,LaborCenters};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\{CreatesSchedules509,CreatesTerminals508};
use Tests\TestCase;
class LaborTerminalsSchedulesIntegrationTest extends TestCase {
 use RefreshDatabase,CreatesSchedules509,CreatesTerminals508;
 public function test_night_personal_entry_kiosk_break_and_site_change_keep_one_budget():void {
  $f=$this->schedulesFixture();$org=$f['e']->organization_id;$this->save509($f,$this->command509($f,['definition'=>$this->definition509('flexible',true)]));config(['attendance.terminals_enabled'=>true]);foreach(LaborTerminals::CAPS as $cap)app(LaborAuthorities::class)->grant($this->dual,$org,['user_id'=>$this->responsible->id,'capability'=>$cap,'expires_at'=>now()->addDays(2)->toIso8601String(),'verified_reference'=>'Integración nocturna ficticia']);
  $this->at509('22:00');$entry=$this->mark509($f,'entry');$f['terminal']=app(LaborTerminals::class)->activate($this->responsible,$org,['point_id'=>$f['point'],'label'=>'Kiosco nocturno ficticio','mode'=>'kiosk','challenge_seconds'=>30]);app(LaborTerminals::class)->pin($this->responsible,$org,$f['period']->id,'246810');$f['number']=DB::table('employee_access_identifiers')->where('id',$f['e']->identifier_id)->value('employee_number');
  $this->at509('23:50');$this->assertSame('applied',$this->terminalMark($f,$this->terminalData($this->terminalContext($f),'break_start'))->result);
  $this->at509('2026-12-02 00:10');$s=app(LaborCenters::class);$center=$s->create($this->responsible,$org,['employer_entity_id'=>$f['employer']->id,'kind'=>'work','name'=>'Obra segunda ficticia']);$point=$s->point($this->responsible,$org,$center,'Entrada');$s->plate($this->responsible,$org,$point);$s->assign($this->responsible,$org,$f['period']->id,$center,'2025-01-01');$f['terminal']=app(LaborTerminals::class)->activate($this->responsible,$org,['point_id'=>$point,'label'=>'Segundo kiosco ficticio','mode'=>'kiosk','challenge_seconds'=>30]);
  $this->assertSame('applied',$this->terminalMark($f,$this->terminalData($this->terminalContext($f),'break_end'))->result);$summary=$this->summary509($f);$this->assertSame('2026-12-01',$summary['operational_date']);$this->assertEquals(1200,$summary['closed_seconds']);$this->assertEquals(2400,$summary['remaining_seconds']);$this->assertSame($entry->id,DB::table('labor_attendance_streams')->value('open_command_id'));$this->assertDatabaseCount('labor_attendance_schedule_contexts',1);
  $this->at509('2026-12-02 07:00');$this->assertSame('applied',$this->terminalMark($f,$this->terminalData($this->terminalContext($f),'exit'))->result);
 }
}
