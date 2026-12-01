<?php
namespace App\Attendance\Offline;
use App\Attendance\LaborControl;
use App\Attendance\Incidents\AdjustedJourney;
use App\Attendance\Schedules\ScheduleProjection;
use Carbon\CarbonImmutable as Time;
use Illuminate\Support\Facades\DB;
final class OfflineSource {
 public static function source(int $org,object $period,int $id,array $event):array {
  LaborControl::enabled($org,'offline_enabled');$d=LaborControl::row('labor_offline_declarations',$org,$id);abort_unless($d->employment_id===$period->id&&$d->kind===$event['kind']&&Time::parse($d->declared_at)->timestamp===Time::parse($event['at'])->timestamp&&!$event['source_id'],422,'La fuente offline debe conservar su hora declarada y relación.');
  abort_if(DB::table('labor_offline_proposal_sources as s')->join('labor_adjustment_decisions as a','s.proposal_id','=','a.proposal_id')->where('s.organization_id',$org)->where('s.declaration_id',$id)->where('a.decision','admitted')->exists(),409,'La declaración offline ya fue admitida.');
  $authorization=LaborControl::row('labor_offline_authorizations',$org,$d->authorization_id);$package=json_decode($authorization->package_json,true);$member=collect($package['roster'])->firstWhere('employment_id',$period->id);abort_unless($package['center_id']===$event['center_id'],422);$at=Time::parse($d->declared_at);$date=$at->setTimezone($member['timezone'])->toDateString();$previous=Time::parse($date)->subDay()->toDateString();$context=$member['schedule'];
  if(isset($member['occurrences'][$date],$member['occurrences'][$previous]))$context=ScheduleProjection::resolveOccurrences($member['occurrences'][$date],$member['occurrences'][$previous],$at);else{$context['operational_date']=$date;$context['resolution']='indeterminate';$context['budget_seconds']=null;$context['coverage_complete']=false;}
  if($context['operational_date']===($member['schedule']['operational_date']??null)){$context['budget_origin']=$member['schedule']['budget_origin']??$member['schedule'];$context['coverage_complete']=$member['schedule']['coverage_complete']??true;}
  return ['id'=>$d->id,'uuid'=>$d->command_uuid,'digest'=>$d->payload_digest,'batch_uuid'=>$d->batch_uuid,'authorization_uuid'=>$authorization->authorization_uuid,'authorization_digest'=>$authorization->package_digest,'actor_user_id'=>$d->actor_user_id,'received_by'=>$d->received_by,'declared_at'=>Time::parse($d->declared_at)->utc()->toIso8601String(),'received_at'=>Time::parse($d->received_at)->utc()->toIso8601String(),'review_reasons'=>json_decode($d->review_reasons_json,true),'payload'=>json_decode($d->payload_json,true),'context'=>$context];
 }
}
