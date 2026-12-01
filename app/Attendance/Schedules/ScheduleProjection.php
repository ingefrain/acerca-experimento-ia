<?php
namespace App\Attendance\Schedules;
use Carbon\CarbonImmutable as Time;
use Illuminate\Support\Facades\DB;

final class ScheduleProjection {
 public function effective(int $org,int $employment,string $date):?object {
  return DB::table('labor_schedule_assignments')->where('organization_id',$org)->where('employment_id',$employment)->whereNull('superseded_at')->where('valid_from','<=',$date)->where(fn($q)=>$q->whereNull('valid_until')->orWhere('valid_until','>',$date))->orderByRaw("CASE WHEN layer='exception' THEN 0 ELSE 1 END")->first();
 }
 /** Enumerating UTC offsets detects gaps and folds rather than silently normalizing wall times. */
 public function instant(string $date,int $minute,int $offset,string $zone):?string {
  $wall=Time::parse($date,'UTC')->addDays($offset)->addMinutes($minute);$tz=new \DateTimeZone($zone);$times=[];
  foreach($tz->getTransitions($wall->timestamp-172800,$wall->timestamp+172800)?:[] as $t){$utc=$wall->subSeconds($t['offset']);if($utc->setTimezone($zone)->format('Y-m-d H:i')===$wall->format('Y-m-d H:i'))$times[$utc->timestamp]=$utc->toIso8601String();}
  return count($times)===1?array_values($times)[0]:null;
 }
 private function occurrence(int $org,object $p,string $date):array {
  $base=['operational_date'=>$date,'timezone'=>$p->calendar_timezone,'resolution'=>'unscheduled','assignment_id'=>null,'version_id'=>null,'policy_version_id'=>null,'planned_start'=>null,'planned_end'=>null,'break_start'=>null,'break_end'=>null,'mode'=>'none','budget_seconds'=>null,'entry_tolerance'=>null,'exit_tolerance'=>null,'warning_minutes'=>null,'offsets'=>[]];
  if($p->status!=='confirmed'||$date<$p->starts_on||($p->ends_on&&$date>$p->ends_on))return array_replace($base,['resolution'=>'employment_inactive']);
  $a=$this->effective($org,$p->id,$date);if(!$a)return $base;
  $v=DB::table('labor_schedule_versions')->where('organization_id',$org)->where('id',$a->version_id)->first();
  if(!$v||!$v->sealed_at||$v->calendar_timezone!==$p->calendar_timezone)return array_replace($base,['resolution'=>'indeterminate']);
  $d=DB::table('labor_schedule_days')->where('organization_id',$org)->where('version_id',$v->id)->where('weekday',Time::parse($date,'UTC')->isoWeekday())->first();
  $base=array_replace($base,['assignment_id'=>$a->id,'version_id'=>$v->id,'warning_minutes'=>$v->warning_minutes,'entry_tolerance'=>$v->entry_tolerance,'exit_tolerance'=>$v->exit_tolerance]);
  if($v->tolerance_mode==='inherit'){$policy=DB::table('labor_schedule_policy_versions')->where('organization_id',$org)->whereNull('superseded_at')->where('effective_from','<=',$date)->orderByDesc('effective_from')->first();$base['policy_version_id']=$policy?->id;$base['entry_tolerance']=$policy?->entry_tolerance;$base['exit_tolerance']=$policy?->exit_tolerance;}
  if(!$d)return array_replace($base,['resolution'=>'indeterminate']);
  if(!$d->working_day)return array_replace($base,['resolution'=>'day_off']);
  $base['planned_start']=$this->instant($date,$d->start_minute,0,$p->calendar_timezone);$base['planned_end']=$this->instant($date,$d->end_minute,$d->end_offset,$p->calendar_timezone);$base['mode']=$d->break_mode;
  if($d->break_mode==='fixed'){$base['break_start']=$this->instant($date,$d->break_start,$d->break_start_offset,$p->calendar_timezone);$base['break_end']=$this->instant($date,$d->break_end,$d->break_end_offset,$p->calendar_timezone);}
  $bad=!$base['planned_start']||!$base['planned_end']||($d->break_mode==='fixed'&&(!$base['break_start']||!$base['break_end']));
  $base['resolution']=$bad?'indeterminate':'scheduled';
  if(!$bad){if($d->break_mode==='flexible')$base['budget_seconds']=$d->budget_minutes*60;foreach(['planned_start','planned_end','break_start','break_end'] as $f)if($base[$f])$base['offsets'][$f]=Time::parse($base[$f])->setTimezone($p->calendar_timezone)->offset;}
  return $base;
 }
 public function resolve(int $org,object $p,Time $at):array {
  $date=$at->setTimezone($p->calendar_timezone)->toDateString();return self::resolveOccurrences($this->occurrence($org,$p,$date),$this->occurrence($org,$p,Time::parse($date)->subDay()->toDateString()),$at);
 }
 public function offlineOccurrences(int $org,object $p,Time $at):array {$date=$at->setTimezone($p->calendar_timezone)->startOfDay();$out=[];foreach([-1,0,1,2] as $offset){$day=$date->addDays($offset)->toDateString();$out[$day]=$this->occurrence($org,$p,$day);}return $out;}
 public static function resolveOccurrences(array $today,array $previous,Time $at):array {
  $inside=[];
  foreach([$previous,$today] as $o)if($o['resolution']==='scheduled'&&$at->gte(Time::parse($o['planned_start']))&&$at->lt(Time::parse($o['planned_end'])))$inside[]=$o;
  if(count($inside)===1)return $inside[0];
  if(count($inside)>1||$today['resolution']==='indeterminate'||$previous['resolution']==='indeterminate')return array_replace($today,['resolution'=>'indeterminate','budget_seconds'=>null]);
  if($today['resolution']==='scheduled')$today['resolution']='outside';return $today;
 }
 public function capture(int $org,object $p,int $entry,Time $received):void {
  $s=$this->resolve($org,$p,$received);$origin=DB::table('labor_attendance_schedule_contexts')->where('organization_id',$org)->where('employment_id',$p->id)->where('operational_date',$s['operational_date'])->whereColumn('entry_id','origin_entry_id')->first();
  $originSnapshot=$origin?json_decode($origin->snapshot_json,true,flags:JSON_THROW_ON_ERROR):$s;
  $start=Time::parse($s['operational_date'],$p->calendar_timezone)->utc();$end=$start->setTimezone($p->calendar_timezone)->addDay()->utc();
  $legacy=DB::table('labor_attendance_commands as c')->where('c.organization_id',$org)->where('c.employment_id',$p->id)->where('c.kind','entry')->where('c.result','applied')->where('c.id','<>',$entry)->where('c.received_at','>=',$start)->where('c.received_at','<',$end)->whereNotExists(fn($q)=>$q->selectRaw('1')->from('labor_attendance_schedule_contexts as x')->whereColumn('x.organization_id','c.organization_id')->whereColumn('x.entry_id','c.id'))->exists();
  $s['budget_origin']=$originSnapshot['budget_origin']??array_intersect_key($originSnapshot,array_flip(['mode','budget_seconds','break_start','break_end','resolution','warning_minutes']));$s['coverage_complete']=($originSnapshot['coverage_complete']??true)&&!$legacy;$s['origin_entry_id']=$origin?->entry_id??$entry;
  $s=app(\App\Attendance\Incidents\EffectiveAttendance::class)->inheritBudget($org,$p,$s);
  $json=ScheduleDefinition::json($s);
  DB::table('labor_attendance_schedule_contexts')->insert(['organization_id'=>$org,'employee_id'=>$p->employee_id,'employment_id'=>$p->id,'entry_id'=>$entry,'operational_date'=>$s['operational_date'],'origin_entry_id'=>$s['origin_entry_id'],'assignment_id'=>$s['assignment_id'],'version_id'=>$s['version_id'],'policy_version_id'=>$s['policy_version_id'],'calendar_timezone'=>$p->calendar_timezone,'resolution'=>$s['resolution'],'snapshot_json'=>$json,'snapshot_hash'=>hash('sha256',$json),'algorithm_version'=>1,'created_at'=>now()]);
 }
 /** Shared 5.09/5.10 balance. Null means indeterminate/not applicable, never a fresh allowance. */
 public static function breakBalance(array $s,?float $seconds,bool $valid=true):array {
  $budget=$s['budget_origin']??$s;
  $complete=($s['coverage_complete']??true)&&$valid&&!in_array($s['resolution'],['legacy','indeterminate'])&&!in_array($budget['resolution'],['legacy','indeterminate']);
  $b=$complete&&$budget['mode']==='flexible'?$budget['budget_seconds']:null;
  $fixed=$complete&&$budget['mode']==='fixed'&&$budget['break_start']&&$budget['break_end']?Time::parse($budget['break_end'])->timestamp-Time::parse($budget['break_start'])->timestamp:null;
  return ['complete'=>$complete,'budget'=>$budget,'budget_seconds'=>$b,'remaining_seconds'=>$b!==null&&$seconds!==null?max($b-$seconds,0):null,'excess_seconds'=>$b!==null&&$seconds!==null?max($seconds-$b,0):null,'fixed_duration_excess'=>$fixed!==null&&$seconds!==null?max($seconds-$fixed,0):null];
 }
 public function summary(int $org,object $p,?Time $at=null):array {
  $at??=Time::now('UTC');if($effective=app(\App\Attendance\Incidents\EffectiveAttendance::class)->summary($org,$p,$at))return $effective;
  $stream=DB::table('labor_attendance_streams')->where('organization_id',$org)->where('employment_id',$p->id)->first();$ctx=$stream?->open_command_id?DB::table('labor_attendance_schedule_contexts')->where('organization_id',$org)->where('entry_id',$stream->open_command_id)->first():null;
  $s=$ctx?json_decode($ctx->snapshot_json,true,flags:JSON_THROW_ON_ERROR):$this->resolve($org,$p,$at);
  if(!$ctx&&$stream?->open_command_id){$entry=DB::table('labor_attendance_commands')->where('organization_id',$org)->where('id',$stream->open_command_id)->first();$s=array_replace($s,['operational_date'=>Time::parse($entry->received_at,'UTC')->setTimezone($p->calendar_timezone)->toDateString(),'resolution'=>'legacy','planned_start'=>null,'planned_end'=>null,'break_start'=>null,'break_end'=>null,'budget_seconds'=>null,'coverage_complete'=>false]);}
  if(!$ctx&&!$stream?->open_command_id){$origin=DB::table('labor_attendance_schedule_contexts')->where('organization_id',$org)->where('employment_id',$p->id)->where('operational_date',$s['operational_date'])->whereColumn('entry_id','origin_entry_id')->first();if($origin){$o=json_decode($origin->snapshot_json,true,flags:JSON_THROW_ON_ERROR);$s['budget_origin']=$o['budget_origin'];$s['coverage_complete']=$o['coverage_complete'];}}
  $entries=DB::table('labor_attendance_schedule_contexts')->where('organization_id',$org)->where('employment_id',$p->id)->where('operational_date',$s['operational_date'])->pluck('entry_id')->all();if($s['resolution']==='legacy')$entries[]=$stream->open_command_id;
  $closed=0.0;$open=null;$included=false;$previous=null;$valid=true;
  foreach(DB::table('labor_attendance_commands')->where('organization_id',$org)->where('employment_id',$p->id)->where('result','applied')->orderBy('id')->cursor() as $c){
   if($c->kind==='entry'){$included=in_array($c->id,$entries);$open=null;$previous=null;}
   if(!$included)continue;$when=Time::parse($c->received_at,'UTC');if($previous&&$when->lt($previous))$valid=false;$previous=$when;
   if($c->kind==='break_start'){if($open)$valid=false;$open=$when;}
   if($c->kind==='break_end'){if(!$open)$valid=false;else{$closed+=($when->format('U.u')-$open->format('U.u'));$open=null;}}
   if($c->kind==='exit'){if($open)$valid=false;$included=false;}
  }
  $elapsed=$open?($at->format('U.u')-$open->format('U.u')):0.0;if($elapsed<0||$closed<0)$valid=false;
  $total=$valid?$closed+$elapsed:null;$balance=self::breakBalance($s,$total,$valid);$budget=$balance['budget'];$complete=$balance['complete'];$b=$balance['budget_seconds'];
  $return=$complete&&$open?($budget['mode']==='flexible'?$open->addSeconds(max(($b??0)-$closed,0))->toIso8601String():($budget['mode']==='fixed'?$budget['break_end']:null)):null;
  return $s+['server_now'=>$at->toIso8601String(),'observed_at'=>$at->toIso8601String(),'stream_revision'=>$stream?->revision??0,'provisional'=>!$ctx,'complete'=>$complete,'closed_seconds'=>$valid?$closed:null,'open_seconds'=>$valid?$elapsed:null,'total_seconds'=>$total,'active_break'=>$open?->toIso8601String(),'remaining_seconds'=>$balance['remaining_seconds'],'excess_seconds'=>$balance['excess_seconds'],'return_at'=>$return,'return_kind'=>$budget['mode']==='fixed'?'previsto':'estimado','fixed_duration_excess'=>$balance['fixed_duration_excess'],'fixed_return_late_seconds'=>$return&&$budget['mode']==='fixed'?max($at->timestamp-Time::parse($return)->timestamp,0):null];
 }
}
