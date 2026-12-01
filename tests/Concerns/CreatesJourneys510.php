<?php
namespace Tests\Concerns;
use App\Attendance\{LaborAuthorities};
use App\Attendance\Journeys\{JourneyAccess,JourneyCalculator};
use Illuminate\Support\Facades\DB;
trait CreatesJourneys510 {
 use CreatesSchedules509;
 protected function journeyFixture(string $mode='flexible',bool $night=false):array {
  $f=$this->schedulesFixture();config(['attendance.journeys_enabled'=>true]);
  foreach(JourneyAccess::CAPS as $cap)app(LaborAuthorities::class)->grant($this->dual,$f['e']->organization_id,['user_id'=>$this->responsible->id,'capability'=>$cap,'expires_at'=>now()->addDays(7)->toIso8601String(),'verified_reference'=>'Motor técnico ficticio 5.10']);
  $this->save509($f,$this->command509($f,['name'=>$mode==='fixed'?'Glop ficticio':'Grupo Talento ficticio','definition'=>$this->definition509($mode,$night)]));return $f;
 }
 protected function calculate510(array $f):array {return app(JourneyCalculator::class)->calculate($this->responsible,$f['e']->organization_id,$f['period']->id);}
 protected function output510(array $ids,string $key='day:2026-12-01'):array {return json_decode(DB::table('labor_journey_result_versions')->where('id',$ids[$key])->value('output_json'),true,flags:JSON_THROW_ON_ERROR);}
 protected function cycle510(array $f,array $events):void {foreach($events as [$time,$kind]){$this->at509($time);$this->assertSame('applied',$this->mark509($f,$kind)->result);}}
}
