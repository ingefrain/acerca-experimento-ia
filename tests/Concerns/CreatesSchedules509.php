<?php
namespace Tests\Concerns;
use App\Attendance\{LaborAuthorities,LaborAttendance,LaborCenters};
use App\Attendance\Schedules\{LaborSchedules,ScheduleAccess,ScheduleProjection};
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
trait CreatesSchedules509 {
 use CreatesFirstAttendance;
 protected function schedulesFixture():array {
  $this->travelTo(Carbon::parse('2026-12-01 06:00:00','America/Mexico_City'));$f=$this->flowFixtures();config(['attendance.schedules_enabled'=>true]);
  foreach(ScheduleAccess::CAPS as $cap)app(LaborAuthorities::class)->grant($this->dual,$f['e']->organization_id,['user_id'=>$this->responsible->id,'capability'=>$cap,'expires_at'=>now()->addDays(7)->toIso8601String(),'verified_reference'=>'Escenario ficticio 5.09']);
  return $f;
 }
 protected function definition509(string $mode='flexible',bool $night=false):array {
  return ['calendar_timezone'=>'America/Mexico_City','tolerance_mode'=>'inherit','days'=>array_map(fn($i)=>['weekday'=>$i,'working_day'=>1,'start_minute'=>$night?1320:480,'end_minute'=>$night?360:1020,'end_offset'=>$night?1:0,'break_mode'=>$mode]+match($mode){'fixed'=>['break_start'=>$night?120:840,'break_start_offset'=>$night?1:0,'break_end'=>$night?180:960,'break_end_offset'=>$night?1:0],'flexible'=>['budget_minutes'=>60],default=>[]},range(1,7))];
 }
 protected function command509(array $f,array $overrides=[]):array {return array_replace(['command_id'=>(string)Str::uuid(),'action'=>'save','name'=>'Grupo Talento ficticio · General','definition'=>$this->definition509(),'employment_ids'=>[$f['period']->id],'valid_from'=>'2026-12-01','reason'=>'Configuración ficticia de aceptación'],$overrides);}
 protected function save509(array $f,array $d):array {$s=app(LaborSchedules::class);$preview=$s->preview($this->responsible,$f['e']->organization_id,$d);return $s->execute($this->responsible,$f['e']->organization_id,$d,$preview['token']);}
 protected function at509(string $time):void {$this->travelTo(Carbon::parse(str_contains($time,'-')?$time:'2026-12-01 '.$time,'America/Mexico_City'));}
 protected function mark509(array $f,string $kind,?string $uuid=null):object {
  return app(LaborAttendance::class)->mark($f['e']->organization_id,$f['credential']['secret'],['context'=>LaborAttendance::context($f['e']->organization_id,$f['e']->id,$f['l']->id),'command_id'=>$uuid??(string)Str::uuid(),'employment_id'=>$f['period']->id,'plate'=>$f['plate']->public_id,'plate_assignment_id'=>LaborCenters::publicPlate($f['plate']->public_id)[1]->id,'kind'=>$kind]);
 }
 protected function summary509(array $f):array{return app(ScheduleProjection::class)->summary($f['e']->organization_id,$f['period']);}
 protected function denied509(callable $call,?int $status=null):void {
  try{DB::transaction($call);$this->fail('Expected a rejected change.');}catch(\Illuminate\Validation\ValidationException $e){if($status)$this->assertSame(422,$status);else $this->assertTrue(true);}catch(\Symfony\Component\HttpKernel\Exception\HttpException $e){if($status)$this->assertSame($status,$e->getStatusCode());else $this->assertTrue(true);}catch(\Illuminate\Database\QueryException $e){if($status)throw $e;$this->assertTrue(true);}
 }
}
