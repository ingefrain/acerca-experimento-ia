<?php
namespace App\Http\Controllers;
use App\Attendance\{LaborControl};
use App\Attendance\Journeys\{JourneyAccess,JourneyCalculator,JourneyAlgorithm};
use App\Models\Organization;
use Carbon\CarbonImmutable as Time;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
final class LaborJourneyController extends Controller {
 public function index(Request $r,int $org) {
  LaborControl::enabled($org,'journeys_enabled');$own=$r->routeIs('labor.journeys.own');
  if($own){[,,$link,$employee]=LaborControl::own($r->user(),$org,false,false);$periods=DB::table('employments')->where('organization_id',$org)->where('employee_id',$employee->id)->orderByDesc('starts_on')->get();}
  else {$periods=JourneyAccess::periods($r->user(),$org);abort_if($periods->isEmpty(),403);}
  $r->validate(['employment'=>'nullable|integer','date'=>'nullable|date_format:Y-m-d']);
  $selected=$r->filled('employment')?$periods->firstWhere('id',(int)$r->input('employment')):null;abort_if($r->filled('employment')&&!$selected,404);
  foreach($periods as $p){$p->name=DB::table('employees')->where('organization_id',$org)->where('id',$p->employee_id)->value('display_name');$p->employer=DB::table('employer_identity_versions')->where('organization_id',$org)->where('id',$p->hire_identity_version_id)->value('legal_name');$p->can_calculate=!$own&&JourneyAccess::allows($r->user(),$org,'journeys.calculate',$p);}
  $q=DB::table('labor_journey_result_versions as r')->where('r.organization_id',$org)->whereIn('r.employment_id',$selected?[$selected->id]:$periods->pluck('id')->all())->where('r.kind','day')->whereNotNull('r.sealed_at')->whereNotExists(fn($s)=>$s->selectRaw('1')->from('labor_journey_result_versions as n')->whereColumn('n.organization_id','r.organization_id')->whereColumn('n.employment_id','r.employment_id')->whereColumn('n.subject_key','r.subject_key')->whereNotNull('n.sealed_at')->whereColumn('n.version','>','r.version'));
  if($r->filled('date'))$q->where('r.operational_date',$r->input('date'));
  $rows=$q->orderByDesc('r.operational_date')->orderByDesc('r.id')->paginate(20)->withQueryString();$organization=Organization::withoutGlobalScope('tenant')->findOrFail($org);
  return view('labor.journeys.index',compact('org','own','periods','rows','organization','selected'));
 }
 public function show(Request $r,int $org,int $result) {
  LaborControl::enabled($org,'journeys_enabled');$row=DB::table('labor_journey_result_versions')->where('organization_id',$org)->where('id',$result)->whereNotNull('sealed_at')->first();abort_unless($row,404);
  $own=$r->routeIs('labor.journeys.own.show');$period=LaborControl::row('employments',$org,$row->employment_id,false);
  if($own){[,,,$employee]=LaborControl::own($r->user(),$org,false,false);abort_unless($employee->id===$period->employee_id,404);}else JourneyAccess::require($r->user(),$org,'journeys.view',$period);
  $input=json_decode($row->input_json,true,flags:JSON_THROW_ON_ERROR);$out=json_decode($row->output_json,true,flags:JSON_THROW_ON_ERROR);
  $adjusted=$row->algorithm!==JourneyAlgorithm::VERSION;
  $replay=$adjusted?\App\Attendance\Offline\OfflineJourney::interpreter($input['admitted_adjustments'])->project($input['facts'],$input['admitted_adjustments']):app(JourneyAlgorithm::class)->project($input['facts']);$episodes=$row->kind==='day'?array_values(array_filter($replay,fn($v)=>$v['kind']==='episode')):[['context'=>$input['context'],'output'=>$out]];
  $versions=DB::table('labor_journey_result_versions')->where('organization_id',$org)->where('employment_id',$period->id)->where('subject_key',$row->subject_key)->whereNotNull('sealed_at')->orderByDesc('version')->get(['id','version','created_at','input_digest']);
  $name=DB::table('employees')->where('organization_id',$org)->where('id',$period->employee_id)->value('display_name');$observed=Time::now('UTC');$current=app(JourneyAlgorithm::class)->project(app(JourneyCalculator::class)->facts($org,$period->id))[$row->subject_key]??null;$stale=$current===null||\App\Attendance\Schedules\ScheduleDefinition::json($current['facts'])!==\App\Attendance\Schedules\ScheduleDefinition::json($input['facts']);
  if($adjusted){$currentFacts=app(JourneyCalculator::class)->facts($org,$period->id);$currentAdjustments=app(\App\Attendance\Incidents\AdjustedJourney::class)->admitted($org,$period->id);$stale=\App\Attendance\Incidents\AdjustedJourney::hash([$currentFacts,$currentAdjustments])!==\App\Attendance\Incidents\AdjustedJourney::hash([$input['facts'],$input['admitted_adjustments']]);}
  $valid=app(JourneyCalculator::class)->reproduce($row);
  return view('labor.journeys.show',compact('org','own','row','input','out','episodes','versions','name','observed','valid','stale'));
 }
 public function calculate(Request $r,int $org,JourneyCalculator $calculator) {
  $r->validate(['employment'=>'required|integer']);$ids=$calculator->calculate($r->user(),$org,(int)$r->input('employment'));
  return redirect()->route('labor.journeys.index',[$org,'employment'=>$r->input('employment')])->with('status',count($ids)?'Cálculos actualizados. Los originales se conservan.':'Todavía no hay hechos registrados para calcular.');
 }
}
