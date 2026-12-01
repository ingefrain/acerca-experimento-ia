<?php
namespace App\Http\Controllers;
use App\Attendance\{LaborAttendance,LaborBinding,LaborCenters,LaborControl};
use App\Models\Organization;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
final class LaborAttendanceController extends Controller {
 public function show(Request $r,int $org,string $plate) {
  LaborControl::enabled($org,'marking_enabled');
  [$p,$a,$center,$point]=LaborCenters::publicPlate($plate);abort_unless($p->organization_id===$org,404);
  return DB::transaction(function()use($r,$org,$plate,$a,$center,$point){
   $challenge=$r->input('challenge');if($challenge){[$qr,$terminal]=\App\Attendance\LaborTerminals::resolveChallenge($org,(string)$challenge);abort_unless($terminal->plate_assignment_id===$a->id,403);}
   $secret=(string)$r->cookie(LaborBindingController::cookie($org));
   [$u,$g,$l,$e]=app(LaborBinding::class)->authenticate($org,$secret);
   $periods=collect();
   foreach(DB::table('employments')->where('organization_id',$org)->where('employee_id',$e->id)->where('status','confirmed')->get() as $candidate){
    try{
     $period=LaborControl::period($org,$e->id,$candidate->id);
     LaborCenters::authorize($period,$center);
     if($point->status!=='active')continue;
     $period->employer_name=DB::table('employer_identity_versions')->where('organization_id',$org)->where('id',$period->hire_identity_version_id)->value('legal_name');
     $periods->push($period);
    }catch(\Symfony\Component\HttpKernel\Exception\HttpException $ex){if($ex->getStatusCode()!==403)throw $ex;}
   }
   $selected=null;
   if($r->has('employment_id')){
    $id=$r->validate(['employment_id'=>'required|integer|min:1'])['employment_id'];
    $selected=$periods->firstWhere('id',(int)$id);abort_unless($selected,403,'Relación no disponible para este punto. Solicita revisión al responsable.');
   }elseif($periods->count()===1)$selected=$periods->first();
   $attendanceState=$selected?\App\Attendance\LaborAttendanceState::snapshot($org,$e->id,$selected):null;
   $scheduleSummary=$selected&&config('attendance.schedules_enabled',false)?app(\App\Attendance\Schedules\ScheduleProjection::class)->summary($org,$selected):null;
   if($r->routeIs('labor.schedules.state')){LaborControl::enabled($org,'schedules_enabled');abort_unless($selected,422);return response()->json(['attendance'=>$attendanceState,'schedule'=>\Illuminate\Support\Arr::except($scheduleSummary,['assignment_id','version_id','policy_version_id','origin_entry_id','offsets','entry_tolerance','exit_tolerance'])]);}
   $confirmation=null;$confirmationGeo=null;
   if($r->filled('receipt')){
    $id=$r->validate(['receipt'=>'required|uuid'])['receipt'];
    $confirmation=app(LaborAttendance::class)->receipt($org,$secret,$id);
    abort_unless($selected&&(int)$confirmation->employment_id===$selected->id,404);
    $confirmationGeo=DB::table('labor_geo_evidence')->where('organization_id',$org)->where('command_id',$confirmation->id)->first();
   }
   $organization=Organization::withoutGlobalScope('tenant')->findOrFail($org);
   $geoContext=$selected?\App\Attendance\LaborGeolocation::context($org,$selected->id,$a->id,$center->id,$point->id):null;
   $context=LaborAttendance::context($org,$e->id,$l->id);
   return view('labor.flow.mark',compact('org','organization','plate','a','center','point','periods','selected','attendanceState','confirmation','confirmationGeo','context','scheduleSummary','geoContext','challenge'));
  });
 }
 public function mark(Request $r,int $org) {
  $result=app(LaborAttendance::class)->mark($org,(string)$r->cookie(LaborBindingController::cookie($org)),$r->only('command_id','employment_id','plate','plate_assignment_id','kind','declared_at','context','geo','challenge'));
  $url=route('labor.flow.receipt',[$org,$result->command_id]);
  $stateUrl=route('labor.flow.mark.show',[$org,$r->input('plate'),'employment_id'=>$result->employment_id,'receipt'=>$result->command_id]);
  if($r->expectsJson())return response()->json(['receipt_url'=>$url,'state_url'=>$stateUrl,'result'=>$result->result,'command_id'=>$result->command_id,'event_label'=>\App\Attendance\LaborAttendanceState::EVENTS[$result->kind],'attendance'=>\App\Attendance\LaborAttendanceState::snapshot($org,$result->employee_id,LaborControl::row('employments',$org,$result->employment_id,false))]);
  return redirect($stateUrl);
 }
 public function receipt(Request $r,int $org,string $command) {
  $record=app(LaborAttendance::class)->receipt($org,(string)$r->cookie(LaborBindingController::cookie($org)),$command);
  return view('labor.flow.receipt',['org'=>$org,'record'=>$record,'receipt'=>json_decode($record->receipt_json,true,flags:JSON_THROW_ON_ERROR)]);
 }
 public function history(Request $r,int $org) {
  LaborControl::enabled($org,'marking_enabled');[$u,$g,$l,$e]=LaborControl::own($r->user(),$org,false,false);
  $records=DB::table('labor_attendance_commands')->where('organization_id',$org)->where('employee_id',$e->id)->orderByDesc('id')->paginate(20);
  return view('labor.flow.history',compact('org','records'));
 }
}
