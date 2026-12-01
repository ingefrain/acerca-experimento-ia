<?php
namespace App\Http\Controllers;
use App\Attendance\{LaborControl,EmployeeContext};
use App\Attendance\Schedules\{ScheduleAccess,LaborSchedules,ScheduleDefinition,ScheduleProjection};
use App\Models\Organization;
use Carbon\CarbonImmutable as Time;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
final class LaborScheduleController extends Controller {
 public function index(Request $r,int $org) {
  LaborControl::enabled($org,'schedules_enabled');$manage=ScheduleAccess::allows($r->user(),$org,'schedules.manage');$policy=ScheduleAccess::allows($r->user(),$org,'schedules.policy');
  $assignable=ScheduleAccess::periods($r->user(),$org,'schedules.assign');$viewable=ScheduleAccess::periods($r->user(),$org);$periods=$viewable->merge($assignable)->unique('id');abort_unless($manage||$policy||$periods->isNotEmpty(),403);
  foreach($periods as $p){$p->employee_number=DB::table('employees as e')->join('employee_access_identifiers as i',fn($j)=>$j->on('i.organization_id','=','e.organization_id')->on('i.id','=','e.identifier_id'))->where('e.organization_id',$org)->where('e.id',$p->employee_id)->value('i.employee_number');$p->display_name=DB::table('employees')->where('organization_id',$org)->where('id',$p->employee_id)->value('display_name');$p->employer_name=DB::table('employer_identity_versions')->where('organization_id',$org)->where('id',$p->hire_identity_version_id)->value('legal_name');}
  $assignments=DB::table('labor_schedule_assignments')->where('organization_id',$org)->whereIn('employment_id',$periods->pluck('id'))->orderByDesc('id')->get();
  $versions=DB::table('labor_schedule_versions')->where('organization_id',$org)->whereNotNull('sealed_at')->orderByDesc('version')->get();
  $templates=DB::table('labor_schedule_templates')->where('organization_id',$org)->orderBy('name')->get()->filter(function($t)use($manage,$assignable,$versions,$assignments){if($manage)return true;$vs=$versions->where('template_id',$t->id);return $vs->contains(fn($v)=>$assignments->contains('version_id',$v->id)||(!$t->archived_at&&$assignable->contains('calendar_timezone',$v->calendar_timezone)));});
  $versions=$versions->filter(fn($v)=>$templates->contains('id',$v->template_id)||$assignments->contains('version_id',$v->id));
  $editing=$r->filled('template')?$templates->firstWhere('id',(int)$r->query('template')):null;abort_if($r->filled('template')&&!$editing,404);
  $definition=$editing?json_decode($editing->draft_json??'null',true):null;$latest=$editing?$versions->firstWhere('template_id',$editing->id):null;
  if(!$editing&&$r->boolean('exception')){ $selected=$assignable->firstWhere('id',(int)$r->query('employment'));abort_unless($selected,403);$date=$r->query('from',Time::now($selected->calendar_timezone)->addDay()->toDateString());$r->validate(['from'=>'sometimes|date_format:Y-m-d']);$a=DB::table('labor_schedule_assignments')->where('organization_id',$org)->where('employment_id',$selected->id)->where('layer','base')->whereNull('superseded_at')->where('valid_from','<=',$date)->where(fn($q)=>$q->whereNull('valid_until')->orWhere('valid_until','>',$date))->first();abort_unless($a,422,'Asigna primero un horario habitual.');$latest=$versions->firstWhere('id',$a->version_id);}

  if(!$definition&&$latest){$definition=array_intersect_key((array)$latest,array_flip(['calendar_timezone','tolerance_mode','entry_tolerance','exit_tolerance','expected_breaks','warning_minutes']));$definition['days']=DB::table('labor_schedule_days')->where('organization_id',$org)->where('version_id',$latest->id)->orderBy('weekday')->get()->map(fn($d)=>array_diff_key((array)$d,array_flip(['id','organization_id','version_id'])))->all();}
  $definition??=['calendar_timezone'=>'America/Mexico_City','tolerance_mode'=>'inherit','days'=>array_map(fn($i)=>['weekday'=>$i,'working_day'=>$i<=5?1:0,'start_minute'=>$i<=5?480:null,'end_minute'=>$i<=5?1020:null,'end_offset'=>$i<=5?0:null,'break_mode'=>'none'],range(1,7))];
  $policies=$policy?DB::table('labor_schedule_policy_versions')->where('organization_id',$org)->orderByDesc('effective_from')->get():collect();
  $organization=Organization::withoutGlobalScope('tenant')->findOrFail($org);
  return view('labor.schedules.index',compact('org','organization','manage','policy','assignable','periods','templates','versions','assignments','editing','definition','latest','policies'));
 }
 public function preview(Request $r,int $org,LaborSchedules $service) {
  $d=$this->payload($r);$review=$service->preview($r->user(),$org,$d);if(isset($d['definition']['calendar_timezone']))\App\Attendance\LaborTimezones::validateSelection($org,$d['definition']['calendar_timezone']);if($r->expectsJson())return response()->json(['html'=>view('labor.schedules.review-content',compact('org','d','review'))->render()]);return view('labor.schedules.review',compact('org','d','review'));
 }
 public function save(Request $r,int $org,LaborSchedules $service) {
  $d=$this->payload($r);try{if(isset($d['definition']['calendar_timezone']))\App\Attendance\LaborTimezones::validateSelection($org,$d['definition']['calendar_timezone']);$result=$service->execute($r->user(),$org,$d,(string)$r->input('preview'));}catch(\Illuminate\Validation\ValidationException $e){if($r->expectsJson())return response()->json(['message'=>'Revisa los datos del horario.','errors'=>$e->errors()],422);return redirect()->route('labor.schedules.index',[$org,'template'=>$d['template_id']??null])->withErrors($e->errors())->withInput(['payload'=>ScheduleDefinition::json($d)]);}catch(\Symfony\Component\HttpKernel\Exception\HttpException $e){if($e->getStatusCode()!==409)throw $e;if($r->expectsJson())return response()->json(['message'=>$e->getMessage()],409);return redirect()->route('labor.schedules.index',[$org,'template'=>$d['template_id']??null])->withErrors(['schedule'=>$e->getMessage()])->withInput(['payload'=>ScheduleDefinition::json($d)]);}
  if($r->expectsJson())return response()->json(['confirmed'=>true,'message'=>'Horario guardado. Relaciones actualizadas: '.$result['assigned'].'.','redirect'=>route('labor.schedules.index',$org)]);
  return redirect()->route('labor.schedules.index',$org)->with('status','Horario guardado. Relaciones actualizadas: '.$result['assigned'].'.');
 }
 private function payload(Request $r):array {
  $r->validate(['payload'=>'required|string|max:60000']);try{$d=json_decode($r->input('payload'),true,64,JSON_THROW_ON_ERROR);}catch(\JsonException){abort(422,'Revisa el formulario.');}abort_unless(is_array($d),422);return $d;
 }
 public function own(Request $r,int $org,ScheduleProjection $projection) {
  LaborControl::enabled($org,'schedules_enabled');[$u,$g,$l,$e]=LaborControl::own($r->user(),$org,false,false);
  $periods=DB::table('employments')->where('organization_id',$org)->where('employee_id',$e->id)->orderByDesc('starts_on')->get();$items=[];
  foreach($periods as $p)$items[]=['period'=>$p,'summary'=>$projection->summary($org,$p),'assignments'=>DB::table('labor_schedule_assignments')->where('organization_id',$org)->where('employment_id',$p->id)->orderByDesc('id')->get()];
  return view('labor.schedules.own',compact('org','items'));
 }
}
