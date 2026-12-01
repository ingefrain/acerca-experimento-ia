<?php
namespace App\Attendance\Incidents;
use App\Attendance\{LaborAttendanceState};
use App\Attendance\Journeys\{JourneyAlgorithm,JourneyCalculator};
use App\Attendance\Schedules\ScheduleProjection;
use Illuminate\Support\Facades\{DB,Schema};
use Carbon\CarbonImmutable as Time;
/** A sealed correction is operational evidence even if the incident UI is later disabled. */
final class EffectiveAttendance {
 public function latest(int $org,int $employment):?object {
  if(!Schema::hasTable('labor_attendance_corrections'))return null;
  return DB::table('labor_attendance_corrections')->where('organization_id',$org)->where('employment_id',$employment)->orderByDesc('id')->first();
 }
 public function facts(int $org,object $p,?object $correction=null):array {
  $correction??=$this->latest($org,$p->id);$facts=app(JourneyCalculator::class)->facts($org,$p->id);if(!$correction)return $facts;
  $saved=json_decode($correction->after_json,true,flags:JSON_THROW_ON_ERROR)['facts'];foreach($facts as $f)if($f['id']>($correction->cutoff_command_id??0))$saved[]=$f;return $saved;
 }
 public function state(int $org,object $p):array {
  $c=$this->latest($org,$p->id);if($c)return app(AdjustedJourney::class)->state($this->facts($org,$p,$c));
  $s=DB::table('labor_attendance_streams')->where('organization_id',$org)->where('employment_id',$p->id)->first();$facts=app(JourneyCalculator::class)->facts($org,$p->id);return ['name'=>LaborAttendanceState::name($s),'entry'=>collect($facts)->firstWhere('id',$s?->open_command_id),'break'=>collect($facts)->firstWhere('id',$s?->break_command_id)];
 }
 public function snapshot(int $org,object $p):?array {
  if(!$this->latest($org,$p->id))return null;$s=$this->state($org,$p);$f=$s['break']??$s['entry'];return ['name'=>$s['name'],'label'=>['idle'=>'Sin jornada activa','open'=>'Jornada activa','break'=>'Descanso en curso'][$s['name']],'actions'=>LaborAttendanceState::actions($s['name']),'since'=>$f?Time::parse($f['received_at'],'UTC')->setTimezone($p->calendar_timezone)->format('d/m/Y H:i'):null,'time_label'=>$s['name']==='break'?'Inicio del descanso':'Entrada efectiva','regularized'=>true];
 }
 public function inheritBudget(int $org,object $p,array $snapshot):array {
  if(!$this->latest($org,$p->id))return $snapshot;
  foreach($this->facts($org,$p) as $f)if($f['result']==='applied'&&$f['kind']==='entry'){$s=$f['schedule']['snapshot']??JourneyAlgorithm::legacy($f);if($s['operational_date']===$snapshot['operational_date']){$snapshot['budget_origin']=$s['budget_origin']??$s;$snapshot['coverage_complete']=$s['coverage_complete']??false;break;}}
  return $snapshot;
 }
 public function summary(int $org,object $p,Time $at):?array {
  if(!$this->latest($org,$p->id))return null;$facts=$this->facts($org,$p);$state=$this->state($org,$p);$entry=$state['entry'];$s=$entry?($entry['schedule']['snapshot']??JourneyAlgorithm::legacy($entry)):app(ScheduleProjection::class)->resolve($org,$p,$at);$s=$this->inheritBudget($org,$p,$s);$projection=app(JourneyAlgorithm::class)->project($facts);$closed=0;$open=null;$valid=true;
  foreach($projection as $item){if($item['kind']!=='episode'||$item['context']['operational_date']!==$s['operational_date'])continue;$out=$item['output'];$closed+=$out['closed_break_seconds'];if($out['status']==='conflict')$valid=false;if($out['open_break'])$open=Time::parse($out['open_break']);}
  $elapsed=$open?$at->timestamp-$open->timestamp:0;if($elapsed<0)$valid=false;$total=$valid?$closed+$elapsed:null;$balance=ScheduleProjection::breakBalance($s,$total,$valid);$budget=$balance['budget'];$return=$balance['complete']&&$open?($budget['mode']==='flexible'?$open->addSeconds(max(($balance['budget_seconds']??0)-$closed,0))->toIso8601String():($budget['mode']==='fixed'?$budget['break_end']:null)):null;
  $revision=DB::table('labor_attendance_streams')->where('organization_id',$org)->where('employment_id',$p->id)->value('revision');
  return $s+['server_now'=>$at->toIso8601String(),'observed_at'=>$at->toIso8601String(),'stream_revision'=>$revision,'provisional'=>!$entry,'complete'=>$balance['complete'],'closed_seconds'=>$valid?$closed:null,'open_seconds'=>$valid?$elapsed:null,'total_seconds'=>$total,'active_break'=>$open?->toIso8601String(),'remaining_seconds'=>$balance['remaining_seconds'],'excess_seconds'=>$balance['excess_seconds'],'return_at'=>$return,'return_kind'=>$budget['mode']==='fixed'?'previsto':'estimado','fixed_duration_excess'=>$balance['fixed_duration_excess'],'fixed_return_late_seconds'=>$return&&$budget['mode']==='fixed'?max($at->timestamp-Time::parse($return)->timestamp,0):null];
 }
}
