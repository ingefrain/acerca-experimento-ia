<?php
namespace App\Http\Controllers;
use App\Attendance\{LaborControl};
use App\Attendance\Incidents\{IncidentAccess,IncidentService};
use App\Attendance\Schedules\ScheduleProjection;
use App\Models\Organization;
use Carbon\CarbonImmutable as Time;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
final class LaborIncidentController extends Controller {
 private function caseAccess(Request $r,int $org,int $id):array {$c=LaborControl::row('labor_incidents',$org,$id,false);$p=LaborControl::row('employments',$org,$c->employment_id,false);IncidentAccess::require($r->user(),$org,'incidents.view',$p,$c->center_id);return [$c,$p];}
 public function index(Request $r,int $org) {
  LaborControl::enabled($org,'incidents_enabled');$own=$r->routeIs('labor.incidents.own');$u=$r->user();$centers=DB::table('labor_centers')->where('organization_id',$org)->get();$periods=DB::table('employments')->where('organization_id',$org)->orderByDesc('id')->get()->filter(function($p)use($u,$org,$own,$centers){if($own)return IncidentAccess::own($u,$org,$p);if(IncidentAccess::allows($u,$org,'incidents.view',$p)||IncidentAccess::allows($u,$org,'adjustments.propose',$p))return true;return $centers->contains(fn($c)=>IncidentAccess::allows($u,$org,'incidents.view',$p,$c->id)||IncidentAccess::allows($u,$org,'adjustments.propose',$p,$c->id));});abort_if($periods->isEmpty(),403);
  foreach($periods as $p){$p->name=DB::table('employees')->where('organization_id',$org)->where('id',$p->employee_id)->value('display_name');$p->can_collect=IncidentAccess::allows($u,$org,'incidents.view',$p)&&IncidentAccess::full($u,$org,$p);$p->centers=$centers->filter(fn($c)=>(int)$c->employer_entity_id===(int)$p->employer_entity_id&&IncidentAccess::allows($u,$org,'adjustments.propose',$p,$c->id));}
  $ids=DB::table('labor_incidents')->where('organization_id',$org)->whereIn('employment_id',$periods->pluck('id'))->get()->filter(fn($c)=>IncidentAccess::allows($u,$org,'incidents.view',$periods->firstWhere('id',$c->employment_id),$c->center_id))->pluck('id');$rows=DB::table('labor_incidents')->whereIn('id',$ids)->orderByDesc('id')->paginate(20);
  foreach($rows as $c){$c->name=$periods->firstWhere('id',$c->employment_id)->name;$c->state=$this->status($c);}$organization=Organization::withoutGlobalScope('tenant')->findOrFail($org);return view('labor.incidents.index',compact('org','own','periods','rows','organization'));
 }
 private function status(object $c):string {$last=DB::table('labor_incident_actions')->where('organization_id',$c->organization_id)->where('case_id',$c->id)->orderByDesc('id')->first();return match($last?->action){'proposed'=>'Propuesta por revisar','resolved'=>'Con resolución registrada','disagreement'=>'Desacuerdo por revisar','state_corrected'=>'Estado de checado corregido',default=>'Abierta / por revisar'};}
 public function show(Request $r,int $org,int $case) {
  [$case,$period]=$this->caseAccess($r,$org,$case);$full=IncidentAccess::full($r->user(),$org,$period);$name=DB::table('employees')->where('organization_id',$org)->where('id',$period->employee_id)->value('display_name');$status=$this->status($case);
  $q=DB::table('labor_attendance_commands')->where('organization_id',$org)->where('employment_id',$period->id);if(!$full)$q->where('center_id',$case->center_id);$facts=$q->orderBy('id')->get();$geo=DB::table('labor_geo_evidence')->where('organization_id',$org)->whereIn('command_id',$facts->pluck('id'))->get()->keyBy('command_id');foreach($facts as $f)$f->geo=$geo[$f->id]??null;
  $proposals=DB::table('labor_adjustment_proposals')->where('organization_id',$org)->where('case_id',$case->id)->orderByDesc('id')->get();$proposal=$proposals->first();$decisions=DB::table('labor_adjustment_decisions')->where('organization_id',$org)->where('case_id',$case->id)->orderByDesc('id')->get();$decision=$proposal?$decisions->firstWhere('proposal_id',$proposal->id):null;$preview=null;$repair=null;$s=app(IncidentService::class);
  if($proposal&&!$decision&&$full)$preview=$s->preview($r->user(),$org,$proposal->id);
  $canPropose=IncidentAccess::allows($r->user(),$org,'adjustments.propose',$period,$case->center_id);$self=DB::table('employee_account_links')->where('organization_id',$org)->where('employee_id',$period->employee_id)->where('user_id',$r->user()->id)->exists();$canResolve=!$self&&IncidentAccess::allows($r->user(),$org,'adjustments.resolve',$period)&&$full;$canCorrect=!$self&&IncidentAccess::allows($r->user(),$org,'attendance.state.correct',$period)&&$full;
  if($decision?->decision==='admitted'&&$canCorrect&&!DB::table('labor_attendance_corrections')->where('decision_id',$decision->id)->exists())$repair=$s->correctPreview($r->user(),$org,$decision->id);
  $centers=DB::table('labor_centers')->where('organization_id',$org)->where('employer_entity_id',$period->employer_entity_id)->when(!$full,fn($q)=>$q->where('id',$case->center_id))->get();
  $actions=DB::table('labor_incident_actions')->where('organization_id',$org)->where('case_id',$case->id)->orderBy('id')->get();$journeys=$full&&config('attendance.journeys_enabled')&&(IncidentAccess::own($r->user(),$org,$period)||\App\Attendance\Journeys\JourneyAccess::allows($r->user(),$org,'journeys.view',$period));
  return view('labor.incidents.show',compact('org','case','period','full','name','status','facts','proposals','proposal','decisions','decision','preview','repair','canPropose','canResolve','canCorrect','self','centers','actions','journeys'));
 }
 private function execute(Request $r,int $org,callable $fn) {try{$result=$fn();return redirect()->route('labor.incidents.show',[$org,$result['case_id']])->with('status','Actuación guardada. Los originales se conservan; no equivale a conformidad del trabajador.');}catch(\Symfony\Component\HttpKernel\Exception\HttpException $e){if($e->getStatusCode()!==409)throw $e;return response()->view('labor.incidents.conflict',['org'=>$org,'message'=>$e->getMessage()],409);}}
 public function open(Request $r,int $org,IncidentService $s) {$r->validate(['employment_id'=>'required|integer']);return $this->execute($r,$org,fn()=>$s->open($r->user(),$org,(int)$r->input('employment_id'),$r->all()));}
 public function collect(Request $r,int $org,IncidentService $s) {$r->validate(['employment_id'=>'required|integer']);$s->collect($r->user(),$org,(int)$r->input('employment_id'));return redirect()->route('labor.incidents.index',$org)->with('status','Hallazgos revisados. Los casos existentes no se duplican.');}
 public function propose(Request $r,int $org,int $case,IncidentService $s) {
  [$c,$p]=$this->caseAccess($r,$org,$case);$data=$r->all();$data['events']=array_values(array_filter($data['events']??[],fn($e)=>!empty($e['kind'])));foreach($data['events'] as &$event){if(!empty($event['local_at'])){$v=\Illuminate\Support\Facades\Validator::make($event,['local_at'=>'required|date_format:Y-m-d\TH:i'])->validate();$local=$v['local_at'];$minute=(int)substr($local,11,2)*60+(int)substr($local,14,2);$at=app(ScheduleProjection::class)->instant(substr($local,0,10),$minute,0,$p->calendar_timezone);abort_unless($at,422,'La hora local es ambigua o inexistente. Solicita revisión antes de proponerla.');$event['at']=$at;}unset($event['local_at']);}unset($event);return $this->execute($r,$org,fn()=>$s->propose($r->user(),$org,$case,$data));
 }
 public function decide(Request $r,int $org,int $proposal,IncidentService $s){return $this->execute($r,$org,fn()=>$s->decide($r->user(),$org,$proposal,$r->all()));}
 public function correct(Request $r,int $org,int $decision,IncidentService $s){return $this->execute($r,$org,fn()=>$s->correct($r->user(),$org,$decision,$r->all()));}
 public function note(Request $r,int $org,int $case,IncidentService $s){return $this->execute($r,$org,fn()=>$s->note($r->user(),$org,$case,$r->all()));}
}
