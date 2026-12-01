<?php
namespace App\Attendance\Journeys;
use App\Attendance\Schedules\{ScheduleDefinition,ScheduleProjection};
use Carbon\CarbonImmutable as Time;

/** Pure technical projection. No writes, payroll rules, implicit admissions or clock-driven closure. */
final class JourneyAlgorithm {
 public const VERSION='journey-510-v1';
 public const POLICY=['unit'=>'seconds','clock'=>'stored_received_at_utc','precision'=>'stored_seconds','tolerance_boundary'=>'inclusive_absolute','intervals'=>'[start,end)','pending'=>'excluded','open'=>'no_definitive_total','recognition'=>'not_implemented','adjustments_contract'=>1];
 public static function instant(string $s):int {return Time::parse($s,'UTC')->timestamp;}
 public static function legacy(array $fact):array {
  $zone=$fact['receipt']['timezone']??'UTC';
  return ['operational_date'=>Time::parse($fact['received_at'],'UTC')->setTimezone($zone)->toDateString(),'timezone'=>$zone,'resolution'=>'legacy','planned_start'=>null,'planned_end'=>null,'break_start'=>null,'break_end'=>null,'mode'=>'none','budget_seconds'=>null,'coverage_complete'=>false,'entry_tolerance'=>null,'exit_tolerance'=>null];
 }
 public function project(array $facts):array {
  $groups=[];$active=null;$last=null;
  foreach($facts as $f){
   if($f['result']==='applied'){$t=self::instant($f['received_at']);$f['clock_conflict']=($f['clock_conflict']??false)||($last!==null&&$t<$last);$last=$t;}
   if($f['result']==='applied'&&$f['kind']==='entry')$active='episode:'.$f['id'];
   $key=$active??'unpaired:'.$f['id'];
   if(!isset($groups[$key]))$groups[$key]=['context'=>$f['schedule']['snapshot']??self::legacy($f),'facts'=>[]];
   $groups[$key]['facts'][]=$f;
   if($f['result']==='applied'&&$f['kind']==='exit')$active=null;
  }
  $results=[];$days=[];
  foreach($groups as $key=>$g){$out=$this->episode($g['facts'],$g['context']);$results[$key]=['kind'=>'episode','context'=>$g['context'],'facts'=>$g['facts'],'output'=>$out];$days[$g['context']['operational_date']][]=$key;}
  foreach($days as $date=>$keys){
   $episodes=array_map(fn($k)=>$results[$k]['output'],$keys);$ctx=$results[$keys[0]]['context'];$all=[];$findings=[];
   foreach($keys as $key){array_push($all,...$results[$key]['facts']);foreach($results[$key]['output']['findings'] as $f)$findings[]=$f+['episode'=>$key];if(!($results[$key]['context']['coverage_complete']??true))$ctx['coverage_complete']=false;}
   $status=in_array('conflict',array_column($episodes,'status'))?'conflict':(in_array('incomplete',array_column($episodes,'status'))?'incomplete':'complete');
   $closed=array_sum(array_column($episodes,'closed_break_seconds'));$balance=ScheduleProjection::breakBalance($ctx,$status==='complete'?$closed:null,$status!=='conflict');
   if(($balance['excess_seconds']??0)>0)$findings[]=['code'=>'break_budget_excess','command_id'=>null];
   if(($balance['fixed_duration_excess']??0)>0)$findings[]=['code'=>'fixed_break_duration_excess','command_id'=>null];
   $knownElapsed=array_sum(array_map(fn($v)=>$v['elapsed_seconds']??0,$episodes));
   $sum=function(string $k)use($episodes){$values=array_column($episodes,$k);return count($values)===count($episodes)&&!in_array(null,$values,true)?array_sum($values):null;};
   $outside=$sum('outside_seconds');$out=['status'=>$status,'operational_date'=>$date,'timezone'=>$ctx['timezone'],'episode_keys'=>$keys,'episode_count'=>count($keys),'elapsed_seconds'=>$status==='complete'?$knownElapsed:null,'known_closed_elapsed_seconds'=>$knownElapsed,'closed_break_seconds'=>$closed,'net_seconds'=>$status==='complete'?$sum('net_seconds'):null,'outside_seconds'=>$outside,'outside_intervals'=>array_merge(...array_column($episodes,'outside_intervals')),'balance'=>$balance,'findings'=>$findings,'recognition'=>null,'adjustment_refs'=>[],'agreement_refs'=>[]];
   $results['day:'.$date]=['kind'=>'day','context'=>$ctx,'facts'=>$all,'output'=>$out];
  }
  return $results;
 }
 public function episode(array $facts,array $ctx):array {
  $entry=null;$exit=null;$open=null;$breaks=[];$findings=[];$timeline=[];$conflict=false;
  $finding=function(string $code,?int $id=null)use(&$findings){$findings[]=['code'=>$code,'command_id'=>$id];};
  foreach($facts as $f){
   $timeline[]=['id'=>$f['id'],'uuid'=>$f['uuid'],'kind'=>$f['kind'],'result'=>$f['result'],'received_at'=>$f['received_at'],'declared_at'=>$f['declared_at'],'center'=>$f['receipt']['center'],'point'=>$f['receipt']['point'],'method'=>$f['capture_method'],'actor_id'=>$f['capture']['author_user_id']??$f['user_id'],'authorship'=>$f['receipt']['authorship']??null,'geography'=>$f['geo']['evaluation']??null];
   if($f['result']!=='applied'){$finding('pending_'.$f['reason'],$f['id']);continue;}
   if($f['clock_conflict']??false){$finding('clock_order_conflict',$f['id']);$conflict=true;}
   if($f['kind']==='entry'){if($entry){$finding('missing_exit',$entry['id']);$conflict=true;}$entry=$f;}
   elseif($f['kind']==='break_start'){if(!$entry)$finding('missing_entry',$f['id']);if($open){$finding('missing_break_end',$open['id']);$conflict=true;}$open=$f;}
   elseif($f['kind']==='break_end'){if(!$open)$finding('missing_break_start',$f['id']);else{$seconds=self::instant($f['received_at'])-self::instant($open['received_at']);if($seconds<0)$conflict=true;$breaks[]=['start_id'=>$open['id'],'end_id'=>$f['id'],'start'=>$open['received_at'],'end'=>$f['received_at'],'seconds'=>$seconds>=0?$seconds:null];$open=null;}}
   elseif($f['kind']==='exit'){$exit=$f;if(!$entry)$finding('missing_entry',$f['id']);}
  }
  if(!$entry)$finding('missing_entry');if(!$exit)$finding('missing_exit');if($open)$finding('missing_break_end',$open['id']);
  if(in_array($ctx['resolution'],['legacy','indeterminate','unscheduled','day_off','employment_inactive']))$finding('schedule_'.$ctx['resolution']);
  $missing=(bool)array_filter($findings,fn($v)=>str_starts_with($v['code'],'missing_'));
  $elapsed=$entry&&$exit?self::instant($exit['received_at'])-self::instant($entry['received_at']):null;
  $closed=array_sum(array_column($breaks,'seconds'));if($elapsed!==null&&($elapsed<0||$closed>$elapsed))$conflict=true;
  $status=$conflict?'conflict':($missing?'incomplete':'complete');
  $outside=null;$intervals=[];$entryDelta=null;$exitDelta=null;$entryWithin=null;$exitWithin=null;
  $scheduled=in_array($ctx['resolution'],['scheduled','outside'])&&$ctx['planned_start']&&$ctx['planned_end'];
  if($scheduled){
   $ps=self::instant($ctx['planned_start']);$pe=self::instant($ctx['planned_end']);
   $entryDelta=$entry?self::instant($entry['received_at'])-$ps:null;$exitDelta=$exit?self::instant($exit['received_at'])-$pe:null;
   $entryWithin=$entryDelta!==null&&$ctx['entry_tolerance']!==null?abs($entryDelta)<=$ctx['entry_tolerance']*60:null;
   $exitWithin=$exitDelta!==null&&$ctx['exit_tolerance']!==null?abs($exitDelta)<=$ctx['exit_tolerance']*60:null;
   if($entryWithin===false)$finding('entry_outside_tolerance',$entry['id']);if($exitWithin===false)$finding('exit_outside_tolerance',$exit['id']);
   if($elapsed!==null&&!$conflict){$start=self::instant($entry['received_at']);$end=self::instant($exit['received_at']);$outside=0;
    foreach([[$start,min($end,$ps),'before'],[max($start,$pe),$end,'after']] as [$a,$b,$side])if($b>$a){$outside+=$b-$a;$intervals[]=['start_utc'=>Time::createFromTimestampUTC($a)->toIso8601String(),'end_utc'=>Time::createFromTimestampUTC($b)->toIso8601String(),'seconds'=>$b-$a,'side'=>$side,'origin_entry_id'=>$entry['id']];}
   }
  }
  $fixed=[];if($scheduled&&$ctx['mode']==='fixed')foreach($breaks as $b)$fixed[]=['start_id'=>$b['start_id'],'start_difference_seconds'=>self::instant($b['start'])-self::instant($ctx['break_start']),'return_difference_seconds'=>self::instant($b['end'])-self::instant($ctx['break_end'])];
  if($outside>0)$finding('outside_schedule_review');
  return ['status'=>$status,'operational_date'=>$ctx['operational_date'],'timezone'=>$ctx['timezone'],'entry'=>$entry['received_at']??null,'exit'=>$exit['received_at']??null,'open_break'=>$open['received_at']??null,'elapsed_seconds'=>$conflict?null:$elapsed,'closed_break_seconds'=>$closed,'net_seconds'=>$status==='complete'?$elapsed-$closed:null,'breaks'=>$breaks,'outside_seconds'=>$outside,'outside_intervals'=>$intervals,'entry_difference_seconds'=>$entryDelta,'exit_difference_seconds'=>$exitDelta,'entry_within_tolerance'=>$entryWithin,'exit_within_tolerance'=>$exitWithin,'fixed_break_differences'=>$fixed,'timeline'=>$timeline,'findings'=>$findings,'recognition'=>null,'adjustment_refs'=>[],'agreement_refs'=>[]];
 }
 /** Observation is transient and explicit: it never changes a version, original or operational stream. */
 public function estimate(array $output,Time $at):?array {
  if(($output['status']??null)!=='incomplete'||!($output['entry']??null)||($output['exit']??null))return null;
  $elapsed=$at->timestamp-self::instant($output['entry']);$open=isset($output['open_break'])?$at->timestamp-self::instant($output['open_break']):0;
  if($elapsed<0||$open<0)return null;
  return ['observed_at'=>$at->utc()->toIso8601String(),'estimated_elapsed_seconds'=>$elapsed,'estimated_break_seconds'=>$output['closed_break_seconds']+$open];
 }
}
