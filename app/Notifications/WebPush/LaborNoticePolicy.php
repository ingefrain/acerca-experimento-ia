<?php
namespace App\Notifications\WebPush;
use App\Models\User;
use App\Attendance\{LaborControl};
use App\Attendance\Incidents\{IncidentAccess,EffectiveAttendance};
use App\Attendance\Offline\OfflineAuthorization;
use App\Attendance\Schedules\ScheduleProjection;
use Carbon\CarbonImmutable as Time;
use Illuminate\Support\Facades\DB;
final class LaborNoticePolicy {
 public function valid(User $u,int $org,string $topic,int $id):bool {try{Subscriptions::access($u,$org);return $this->reason($u,$org,$topic,$id);}catch(\Symfony\Component\HttpKernel\Exception\HttpException|\Illuminate\Database\Eloquent\ModelNotFoundException $e){return false;}}
 private function reason(User $u,int $org,string $topic,int $id):bool {
  if(in_array($topic,['sync_reminder','preparation_expiring'])){$a=LaborControl::row('labor_offline_authorizations',$org,$id,false);app(OfflineAuthorization::class)->current($u,$a,capture:true);if(DB::table('labor_control_events')->where('organization_id',$org)->where('action','offline.reminders.finished')->where('subject_id',$id)->exists())return false;$minutes=(int)(DB::table('push_preferences')->where('organization_id',$org)->where('user_id',$u->id)->where('topic',$topic)->value('advance_minutes')??15);return $topic==='sync_reminder'?Time::parse($a->issued_at)->addHours(1)->lte(now()):Time::parse($a->expires_at)->subMinutes($minutes)->lte(now());}
  if($topic==='binding_approved'){$r=LaborControl::row('labor_binding_requests',$org,$id,false);return $r->user_id===$u->id&&$r->status==='approved'&&Time::parse($r->expires_at)->gt(now());}
  if(in_array($topic,['incident_opened','incident_resolved'])){$c=LaborControl::row('labor_incidents',$org,$id,false);$p=LaborControl::row('employments',$org,$c->employment_id,false);if(!IncidentAccess::allows($u,$org,'incidents.view',$p,$c->center_id))return false;$resolved=DB::table('labor_adjustment_decisions')->where('organization_id',$org)->where('case_id',$id)->exists();return $topic==='incident_resolved'?$resolved:!$resolved;}
  if($topic==='offline_review'){$d=LaborControl::row('labor_offline_declarations',$org,$id,false);$p=LaborControl::row('employments',$org,$d->employment_id,false);return IncidentAccess::full($u,$org,$p)&&IncidentAccess::allows($u,$org,'adjustments.propose',$p)&&app(\App\Attendance\Offline\OfflineReceiver::class)->receipt($d)['status']==='pending_review';}
  $p=LaborControl::row('employments',$org,$id,false);LaborControl::period($org,$p->employee_id,$p->id);if(!IncidentAccess::own($u,$org,$p))return false;$state=app(EffectiveAttendance::class)->state($org,$p);$s=app(ScheduleProjection::class)->summary($org,$p);if($topic==='incomplete_journey')return $state['name']!=='idle'&&!empty($s['planned_end'])&&Time::parse($s['planned_end'])->lt(now());if($state['name']!=='break'||$s['remaining_seconds']===null)return false;$minutes=(int)(DB::table('push_preferences')->where('organization_id',$org)->where('user_id',$u->id)->where('topic',$topic)->value('advance_minutes')??5);return $topic==='break_exhausted'?$s['remaining_seconds']<=0:($topic==='break_warning'&&$s['remaining_seconds']>0&&$s['remaining_seconds']<=$minutes*60);
 }
 public function candidates(User $u,int $org,string $topic):array {
  $q=match($topic){'sync_reminder','preparation_expiring'=>DB::table('labor_offline_authorizations')->where('actor_user_id',$u->id),'binding_approved'=>DB::table('labor_binding_requests')->where('user_id',$u->id),'incident_opened','incident_resolved'=>DB::table('labor_incidents'),'offline_review'=>DB::table('labor_offline_declarations'),default=>DB::table('employments')};return $q->where('organization_id',$org)->orderByDesc('id')->limit(100)->pluck('id')->all();
 }
 public function identity(int $org,string $topic,int $subject):string {if(in_array($topic,['break_warning','break_exhausted','incomplete_journey'])){$p=LaborControl::row('employments',$org,$subject,false);$s=app(EffectiveAttendance::class)->state($org,$p);return (string)($s['entry']['id']??'unknown').':'.(string)($s['break']['id']??'none');}return (string)$subject;}
 public function destination(int $org,string $topic,int $id):string{return match($topic){'sync_reminder','preparation_expiring'=>'/laboral/'.$org.'/captura','offline_review'=>'/laboral/'.$org.'/captura/revision','incident_opened','incident_resolved'=>'/laboral/'.$org.'/incidencias/'.$id,'binding_approved'=>'/mi-espacio',default=>'/mi-espacio'};}
}
