<?php
namespace App\Http\Controllers;
use App\Attendance\{LaborControl,LaborCenters,LaborPolicy,LaborGeolocation};
use App\Attendance\Schedules\ScheduleAccess;
use App\Tenancy\OrganizationContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;
/** Guided composition only: writes remain in the existing controllers and domain services. */
final class LaborWizardController extends Controller {
 public function show(Request $r,int $org,OrganizationContext $context) {
  $r->validate(['step'=>'sometimes|integer|between:1,7','point'=>'sometimes|nullable|integer','method'=>'sometimes|in:pending,personal,portable,kiosk,later']);
  $data=app(LaborCenterController::class)->data($r,$org);extract($data);
  abort_if($center&&$center->status!=='active',409,'La obra está cerrada. Consulta su ficha; este asistente no reactiva centros.');
  $captureMethod=$r->query('method','pending');$cp=$center?$points->where('center_id',$center->id)->where('status','active'):collect();
  $point=$r->filled('point')?$cp->firstWhere('id',(int)$r->query('point')):$cp->first();abort_if($r->filled('point')&&!$point,404);
  $currentPlates=$point?$plates->where('point_id',$point->id):collect();$workers=[];
  if($center)foreach($periods->where('employer_entity_id',$center->employer_entity_id) as $p){
   $active=false;$allowed=false;try{LaborControl::period($org,$p->employee_id,$p->id);$active=true;LaborCenters::authorize($p,$center);$allowed=true;}catch(HttpException $e){if($e->getStatusCode()!==403)throw $e;}
   $policy=DB::table('labor_center_policies')->where('organization_id',$org)->where('employment_id',$p->id)->whereNull('closed_at')->first();
   $workers[]=['period'=>$p,'active'=>$active,'allowed'=>$allowed,'policy'=>$policy?->mode];
  }
  $enabledWorkers=collect($workers)->where('allowed',true)->count();$requiredGeo=false;$geoOk=null;$geoVisible=!config('attendance.geolocation_enabled');
  if($center&&config('attendance.geolocation_enabled')){
   $geoVisible=(bool)(LaborControl::authority($r->user(),$org,'geo.policy')||LaborControl::authority($r->user(),$org,'geo.configure',$center->employer_entity_id,$center->id));
   if($geoVisible){$policy=LaborGeolocation::policy($org);$requiredGeo=$policy?->mode==='required';$circle=$point?LaborGeolocation::circle($org,$center->id,$point->id):null;$geoOk=!$requiredGeo||($circle&&$circle->radius>=$policy->min_radius&&$circle->radius<=$policy->max_radius);}
  }
  $domain=app(LaborPolicy::class);$employeeData=null;$domainContext=(int)$r->session()->get('organization_id')===$org&&$r->user()->organizations()->withoutGlobalScope('tenant')->whereKey($org)->wherePivot('is_active',true)->exists();
  // Read-only scoped view context; no session switch. Mutations re-check the real admin context.
  if($domainContext){$context=clone $context;$context->organization=$organization;$context->user=$r->user();}
  if($domainContext&&$domain->allows($r->user(),$organization,'employee.view')){$response=app(LaborController::class)->index($r,$context);if($response instanceof \Illuminate\View\View)$employeeData=$response->getData();}
  $canEmployer=$domainContext&&$domain->allows($r->user(),$organization,'employer.manage');
  $canSchedules=config('attendance.schedules_enabled')&&(ScheduleAccess::allows($r->user(),$org,'schedules.manage')||ScheduleAccess::allows($r->user(),$org,'schedules.assign'));
  $needsPlace=in_array($captureMethod,['personal','portable','kiosk'],true);$checks=[];
  $add=function($label,$state,$hint)use(&$checks){$checks[]=compact('label','state','hint');};
  $add('Obra activa',$center&&$center->status==='active'?'complete':'required','Crear o reutilizar una obra autorizada.');
  $add('Método de checado',$captureMethod==='pending'?'required':($captureMethod==='later'?'optional':'selected'),$captureMethod==='later'?'Sólo planificación: todavía no se habilita ningún método.':'La elección del asistente es una preferencia del recorrido, no cambia políticas ni permisos.');
  $add('Punto de asistencia',!$needsPlace?'optional':($point?'complete':'required'),'Los métodos actuales en sitio utilizan un punto.');
  $add('Placa vigente',!$needsPlace?'optional':($currentPlates->isNotEmpty()?'complete':'required'),'El motor actual requiere una placa también para activar terminales. No obliga a imprimir un QR para captura asistida.');
  $add('Ubicación',!$needsPlace?'optional':(!$geoVisible?'unknown':($requiredGeo?($geoOk?'complete':'required'):'optional')),$geoVisible?($requiredGeo?'Exigida por la política empresarial; el asistente no la puede omitir.':'La política no exige ubicación. Una geocerca es opcional.'):'No se evaluó la política con estas facultades. Solicita revisión autorizada.');
  $add('Trabajadores habilitados',$enabledWorkers>0?'complete':($needsPlace?'required':'optional'),"$enabledWorkers relaciones vigentes autorizadas en esta obra; cualquier centro activo no requiere asignación redundante.");
  if($captureMethod==='personal')$add('Preparación personal','unknown','Comprueba cuenta, asociación aceptada, recepción del aviso y credencial de cada trabajador con sus responsables. No se emiten desde el asistente ni se deducen de una asignación.');
  if(in_array($captureMethod,['portable','kiosk'],true))$add('Dispositivo de terminal','required','Activa el dispositivo destinado a operar con su responsable. Una terminal en otro navegador no prueba que éste esté preparado. Kiosco cierra la sesión administrativa.');
  $add('Horario','recommended','Reutiliza o crea un horario si lo necesitas. No es obligatorio para registrar hechos reales.');
  $add('Prueba operativa','test','Pendiente hasta una comprobación real en el dispositivo; nunca se registra asistencia automáticamente.');
  $done=collect($checks)->where('state','complete')->count();$indispensable=collect($checks)->whereIn('state',['required','unknown'])->count();
  $suggested=!$center?1:(!$point&&$captureMethod!=='later'?2:($needsPlace&&$currentPlates->isEmpty()?3:($needsPlace&&$requiredGeo&&!$geoOk?4:($needsPlace&&!$enabledWorkers?5:($captureMethod==='pending'?6:7)))));
  $step=(int)$r->query('step',$suggested);if(!$center)$step=1;
  $base=route('labor.wizard',array_filter([$org,$center?->id]));$url=fn($n)=>$base.'?'.http_build_query(array_filter(['step'=>$n,'method'=>$captureMethod,'point'=>$point?->id],fn($v)=>$v!==null));
  return view('labor.wizard.index',$data+compact('captureMethod','cp','point','currentPlates','workers','enabledWorkers','requiredGeo','geoOk','geoVisible','employeeData','canEmployer','canSchedules','domainContext','checks','done','indispensable','step','url','base'));
 }
}
