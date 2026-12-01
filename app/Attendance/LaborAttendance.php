<?php
namespace App\Attendance;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\{DB,Validator,RateLimiter};
use Symfony\Component\HttpKernel\Exception\HttpException;
final class LaborAttendance {
 public static function context(int $org,int $employee,int $link):string {return hash_hmac('sha256',$org.':'.$employee.':'.$link,(string)config('app.key'));}
 public function mark(int $org,string $secret,array $input):object {return $this->execute($org,$secret,$input,false);}
 public function terminalMark(int $org,string $secret,array $input):object {return $this->execute($org,$secret,$input,true);}
 public function collectiveMark(\App\Models\User $actor,int $org,object $batch,array $item):object {
  LaborControl::enabled($org,'collective_enabled');$batch=LaborControl::row('labor_capture_batches',$org,$batch->id);abort_unless($batch->actor_user_id===$actor->id,403);$t=LaborControl::row('labor_terminals',$org,$batch->terminal_id);$p=LaborControl::row('employments',$org,(int)$item['employment_id']);$a=LaborControl::row('labor_plate_assignments',$org,$t->plate_assignment_id);$plate=LaborControl::row('labor_plates',$org,$a->plate_id);$payload=json_decode($batch->payload_json,true,flags:JSON_THROW_ON_ERROR);
  $input=['context'=>self::context($org,$p->employee_id,0),'command_id'=>$item['command_uuid'],'employment_id'=>$p->id,'plate'=>$plate->public_id,'plate_assignment_id'=>$a->id,'kind'=>$payload['kind']];
  return $this->execute($org,'',$input,true,['actor'=>$actor,'terminal'=>$t->id,'reason'=>$payload['reason'],'batch_uuid'=>$batch->batch_uuid,'captured_at'=>$batch->captured_at]);
 }
 private function execute(int $org,string $secret,array $input,bool $terminal,?array $collective=null):object {
  LaborControl::enabled($org,'marking_enabled');LaborControl::enabled($org,'centers_enabled');
  $d=Validator::make($input,['context'=>'required|string|size:64','command_id'=>'required|uuid','employment_id'=>'required|integer','plate'=>'required|string|regex:/\A[a-f0-9]{40}\z/','plate_assignment_id'=>'required|integer','kind'=>'required|in:entry,break_start,break_end,exit','declared_at'=>'nullable|date'])->validate();
  $d=['context'=>$d['context'],'command_id'=>strtolower($d['command_id']),'employment_id'=>(int)$d['employment_id'],'plate'=>$d['plate'],'plate_assignment_id'=>(int)$d['plate_assignment_id'],'kind'=>$d['kind'],'declared_at'=>isset($d['declared_at'])?CarbonImmutable::parse($d['declared_at'])->utc()->format('Y-m-d\TH:i:s.u\Z'):null];
  if(isset($input['geo'])&&config('attendance.geolocation_enabled',false))$d['geo']=LaborGeolocation::normalize($input['geo']);
  if($terminal)$d['capture_context']=LaborTerminals::hash((string)($input['capture_context']??''));
  if(!empty($input['challenge']))$d['challenge']=LaborTerminals::hash((string)$input['challenge']);
  $d+=($collective?['collective_batch'=>$collective['batch_uuid']]:[]);
  $hash=hash('sha256',json_encode($d,JSON_THROW_ON_ERROR));$received=$collective?CarbonImmutable::parse($collective['captured_at'],'UTC'):CarbonImmutable::now('UTC');
  try {
   return DB::transaction(function()use($org,$secret,$d,$hash,$received,$terminal,$input,$collective){
    $capture=null;
    if($terminal){$principal=$collective?app(LaborTerminals::class)->collectivePrincipal($collective['actor'],$org,$collective['terminal'],$d['employment_id'],$collective['reason']):app(LaborTerminals::class)->principal($org,$secret,$input);$u=$principal['actor'];$e=$principal['employee'];$l=(object)['id'=>null];$credential=(object)['id'=>null];$capture=$principal['capture'];}
    else [$u,$g,$l,$e,$credential]=app(LaborBinding::class)->authenticate($org,$secret);
    abort_unless(hash_equals(self::context($org,$e->id,$l->id??0),$d['context']),409,'Cambió el titular de este navegador. Vuelve a abrir el punto de checado.');
    $key='labor-mark:'.$org.':'.$e->id;abort_if(RateLimiter::tooManyAttempts($key,30),429,'Demasiadas solicitudes. Conserva el mismo comando y espera un minuto.');
    RateLimiter::hit($key,60);
    $period=LaborControl::period($org,$e->id,$d['employment_id']);
    $prior=DB::table('labor_attendance_commands')->where('organization_id',$org)->where('employee_id',$e->id)->where('command_id',$d['command_id'])->first();
    if($prior){
     abort_unless(hash_equals($prior->payload_hash,$hash),409,'El comando ya existe con un contenido distinto.');
     $center=LaborControl::row('labor_centers',$org,$prior->center_id);LaborCenters::authorize($period,$center);
     return $prior;
    }
    [$plate,$assignment,$context,$point]=LaborCenters::publicPlate($d['plate']);
    abort_unless($plate->organization_id===$org,404);
    $center=LaborControl::row('labor_centers',$org,$assignment->center_id);
    $point=LaborControl::row('labor_points',$org,$assignment->point_id);
    LaborControl::row('labor_plates',$org,$plate->id);
    $actual=DB::table('labor_plate_assignments')->where('organization_id',$org)->where('plate_id',$plate->id)->whereNull('closed_at')->lockForUpdate()->first();
    abort_unless($actual&&$actual->id===$assignment->id&&$actual->id===$d['plate_assignment_id'],409,'La placa cambió de destino. Escanea nuevamente y revisa el lugar antes de checar.');
    abort_unless($point->status==='active',403,'Punto cerrado. Reporta la incidencia al responsable.');
    [$policy,$specific]=LaborCenters::authorize($period,$center);
    if(isset($d['challenge'])){abort_if($terminal,422);$capture=LaborTerminals::challengeCapture($org,(string)$input['challenge'],$period,$actual,$d['kind']);}
    $stream=DB::table('labor_attendance_streams')->where('organization_id',$org)->where('employment_id',$period->id)->lockForUpdate()->first();
    if(!$stream){
     DB::table('labor_attendance_streams')->insert(['organization_id'=>$org,'employee_id'=>$e->id,'employment_id'=>$period->id]);
     $stream=DB::table('labor_attendance_streams')->where('organization_id',$org)->where('employment_id',$period->id)->first();
    }
    $day=$received->setTimezone($period->calendar_timezone)->toDateString();
    $corrected=app(\App\Attendance\Incidents\EffectiveAttendance::class)->latest($org,$period->id);
    $effectiveState=$corrected?app(\App\Attendance\Incidents\EffectiveAttendance::class)->state($org,$period):null;
    $state=$effectiveState['name']??LaborAttendanceState::name($stream);
    $incompatible=LaborAttendanceState::incompatibility($state,$d['kind']);
    if($effectiveState&&$effectiveState['last_at']!==null&&$received->timestamp<$effectiveState['last_at'])$incompatible=$incompatible??'effective_clock_review';
    $geo=LaborGeolocation::evaluate($org,$period,$actual,$d['geo']??null,$received);
    if($geo&&$geo['evaluation']!=='interior')$incompatible=$incompatible??'geographic_review';
    $result=$incompatible?'pending_review':'applied';
    $reason=$incompatible??match($d['kind']){'entry'=>'entry_opened','break_start'=>'break_started','break_end'=>'break_ended','exit'=>'exit_closed'};
    $persisted=CarbonImmutable::now('UTC');
    $receipt=['command_id'=>$d['command_id'],'kind'=>$d['kind'],'result'=>$result,'reason'=>$reason,'center'=>$center->name,'point'=>$point->name,'received_at'=>$received->toIso8601String(),'persisted_at'=>$persisted->toIso8601String(),'declared_at'=>$d['declared_at'],'timezone'=>$period->calendar_timezone,'employment_id'=>$period->id,'capture_method'=>$capture['method']??'personal','authorship'=>$capture&&$capture['method']==='assisted'?'Registrado por el responsable; no es aceptación personal del trabajador.':null,'collective_batch'=>$collective['batch_uuid']??null,'location_provenance'=>$collective?'No se atribuye ubicación del residente al teléfono del trabajador.':null,'notice'=>'La recepción no es conformidad con jornadas ni un cálculo final.'];
    $id=DB::table('labor_attendance_commands')->insertGetId(['organization_id'=>$org,'employee_id'=>$e->id,'employment_id'=>$period->id,'employer_entity_id'=>$period->employer_entity_id,'user_id'=>$u?->id,'link_id'=>$l->id,'credential_id'=>$credential->id,'command_id'=>$d['command_id'],'payload_hash'=>$hash,'kind'=>$d['kind'],'result'=>$result,'reason'=>$reason,'center_id'=>$center->id,'point_id'=>$point->id,'plate_assignment_id'=>$actual->id,'policy_id'=>$policy->id,'center_assignment_id'=>$specific?->id,'declared_at'=>$d['declared_at'],'received_at'=>$received,'persisted_at'=>$persisted,'receipt_json'=>json_encode($receipt,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)]+($capture?['capture_method'=>$capture['method']]:[]));
    if($capture)LaborTerminals::captured($org,LaborControl::row('labor_attendance_commands',$org,$id,false),$capture);
    if($geo)DB::table('labor_geo_evidence')->insert($geo+['organization_id'=>$org,'command_id'=>$id]);
    if($result==='applied'&&$d['kind']==='entry'&&config('attendance.schedules_enabled',false))app(\App\Attendance\Schedules\ScheduleProjection::class)->capture($org,$period,$id,$received);
    if($result==='applied'){
     $change=match($d['kind']){
      'entry'=>['open_command_id'=>$id,'break_command_id'=>null,'center_id'=>$center->id,'local_date'=>$day],
      'break_start'=>['break_command_id'=>$id],
      'break_end'=>['break_command_id'=>null],
      'exit'=>['open_command_id'=>null,'break_command_id'=>null,'center_id'=>null,'local_date'=>null],
     };
     DB::table('labor_attendance_streams')->where('organization_id',$org)->where('employment_id',$period->id)->update(($corrected?[]:$change)+['revision'=>$stream->revision+1]);
    }
    return LaborControl::row('labor_attendance_commands',$org,$id,false);
   },3);
  } catch(HttpException $ex){
   // Technical rejection is separate from attendance. Never store credentials or raw request payloads.
   if(in_array($ex->getStatusCode(),[403,404,409,422,429],true)){
    $holder=DB::table('labor_browser_credentials')->where('organization_id',$org)->where('secret_hash',hash('sha256',$secret))->first();
    DB::table('labor_attendance_rejections')->insert(['organization_id'=>$org,'employee_id'=>$holder?->employee_id,'command_id'=>$d['command_id'],'http_status'=>$ex->getStatusCode(),'reason'=>'technical_rejection','received_at'=>$received]);
   }
   throw $ex;
  }
 }
 public function receipt(int $org,string $secret,string $command):object {
  LaborControl::enabled($org,'marking_enabled');
  return DB::transaction(function()use($org,$secret,$command){
   [$u,$g,$l,$e]=app(LaborBinding::class)->authenticate($org,$secret);
   $r=DB::table('labor_attendance_commands')->where('organization_id',$org)->where('employee_id',$e->id)->where('command_id',$command)->first();abort_unless($r,404);return $r;
  },3);
 }
}
