<?php
namespace Tests\Concerns;
use App\Attendance\{LaborAuthorities,LaborTerminals,LaborCenters,LaborAttendance};
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
trait CreatesTerminals508 {
 use CreatesFirstAttendance;
 protected function terminalFixtures(string $mode='kiosk'):array {
  $f=$this->flowFixtures();$org=$f['e']->organization_id;config(['attendance.terminals_enabled'=>true]);
  foreach(LaborTerminals::CAPS as $cap)app(LaborAuthorities::class)->grant($this->dual,$org,['user_id'=>$this->responsible->id,'capability'=>$cap,'expires_at'=>now()->addDay()->toIso8601String(),'verified_reference'=>'Terminal fixture authority']);
  $f['terminal']=app(LaborTerminals::class)->activate($this->responsible,$org,['point_id'=>$f['point'],'label'=>'Terminal ficticia Horizonte','mode'=>$mode,'challenge_seconds'=>30]);
  app(LaborTerminals::class)->pin($this->responsible,$org,$f['period']->id,'246810');$f['number']=DB::table('employee_access_identifiers')->where('id',$f['e']->identifier_id)->value('employee_number');return $f;
 }
 protected function terminalContext(array $f):array {return app(LaborTerminals::class)->identify($f['e']->organization_id,$f['terminal']['secret'],['number'=>$f['number'],'pin'=>'246810'],'127.0.0.1');}
 protected function terminalData(array $context,string $kind='entry'):array{return \Illuminate\Support\Arr::only($context,['capture_context','context','employment_id','plate','plate_assignment_id'])+['command_id'=>(string)Str::uuid(),'kind'=>$kind];}
 protected function terminalMark(array $f,array $d):object{return app(LaborAttendance::class)->terminalMark($f['e']->organization_id,$f['terminal']['secret'],$d);}
 protected function personalData(array $f,string $kind='entry'):array{return ['context'=>LaborAttendance::context($f['e']->organization_id,$f['e']->id,$f['l']->id),'command_id'=>(string)Str::uuid(),'employment_id'=>$f['period']->id,'plate'=>$f['plate']->public_id,'plate_assignment_id'=>LaborCenters::publicPlate($f['plate']->public_id)[1]->id,'kind'=>$kind];}
}
