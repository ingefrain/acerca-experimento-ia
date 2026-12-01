<?php
namespace App\Attendance;
use App\Models\{User,Organization};
use App\Attendance\Schedules\ScheduleAccess;
use Illuminate\Support\Facades\DB;
use Carbon\CarbonImmutable;
/** Read-only observations. Never grants access, gates marking, or persists progress. */
final class LaborSetup {
 public function summary(User $user,int $org):?array {
  if(!LaborPolicy::enabled()||!EmployeeAccessFeature::allows($org))return null;
  $o=Organization::withoutGlobalScope('tenant')->find($org);if(!$o||!$o->is_active)return null;
  LaborControl::actor($user);$domain=app(LaborPolicy::class);$steps=[];$centers=collect();$people=[];$centerRows=[];
  $has=fn($cap)=>LaborControl::authority($user,$org,$cap)!==null;
  $table=fn($name)=>DB::table($name)->where('organization_id',$org);
  $add=function($key,$label,$kind,$done,$hint,$url=null)use(&$steps){$steps[] = compact('key','label','kind','done','hint','url');};
  $employerView=$domain->allows($user,$o,'employer.view');
  $employers=$employerView?$table('employer_entities')->where('status','active')->get():collect();
  $identities=$employers->filter(fn($e)=>$table('employer_identity_versions')->where('employer_entity_id',$e->id)->exists())->count();
  $add('identity','Identidad patronal','Indispensable', $employerView?($identities>0&&$identities===$employers->count()):null,$employerView?"$identities entidades activas con identidad registrada.":'Sin visibilidad de identidades: solicita revisión al responsable.',$employerView?route('labor.navigation.open',[$org,'employers']):null);
  $privacyScope=config('attendance.privacy_enabled')?$table('employer_entities')->where('status','active')->get()->filter(fn($e)=>LaborControl::authority($user,$org,'privacy.manage',$e->id)):collect();
  $privacyVisible=config('attendance.privacy_enabled')&&($privacyScope->isNotEmpty()||$has('privacy.manage'));$privacyCount=$privacyScope->filter(fn($e)=>$table('labor_privacy_versions')->where('employer_entity_id',$e->id)->where('effective_at','<=',now())->exists())->count();
  $add('privacy','Aviso de privacidad','Revisión necesaria · no bloquea hechos',$privacyVisible?($privacyScope->isNotEmpty()&&$privacyCount===$privacyScope->count()):null,$privacyVisible?"$privacyCount de ".$privacyScope->count().' patronales autorizadas con aviso vigente. Revisa su contenido y recepción; no certifica cumplimiento.':'Solicita revisión a una persona con facultad de privacidad.',$privacyVisible?route('labor.flow.privacy.directory',$org):null);
  $scheduleVisible=config('attendance.schedules_enabled')&&($has('schedules.manage')||$has('schedules.view')||$has('schedules.assign'));
  $schedules=$scheduleVisible?$table('labor_schedule_templates')->whereNull('archived_at')->whereIn('id',$table('labor_schedule_versions')->whereNotNull('sealed_at')->whereNotNull('template_id')->select('template_id'))->count():0;
  $add('schedules','Horarios','Recomendado',$scheduleVisible?$schedules>0:null,$scheduleVisible?"$schedules horarios disponibles. Un trabajador puede registrar hechos sin horario asignado.":'Horarios fuera de tu alcance o función deshabilitada.',$scheduleVisible?route('labor.schedules.index',$org):null);
  if(config('attendance.centers_enabled'))$centers=$table('labor_centers')->where('status','active')->get()->filter(fn($c)=>LaborControl::authority($user,$org,'centers.manage',$c->employer_entity_id,$c->id));
  $centersVisible=$centers->isNotEmpty()||(config('attendance.centers_enabled')&&$has('centers.manage'));
  $geoVisible=config('attendance.geolocation_enabled')&&$has('geo.policy');$geoPolicy=$geoVisible?LaborGeolocation::policy($org):null;
  foreach($centers as $c){$points=$table('labor_points')->where('center_id',$c->id)->where('status','active')->get();$covered=$points->filter(fn($point)=>$table('labor_plate_assignments')->where('point_id',$point->id)->whereNull('closed_at')->exists())->count();$centerRows[]=['name'=>$c->name,'points'=>$points->count(),'covered'=>$covered,'done'=>$covered>0,'url'=>route('labor.flow.centers',$org)];}
  $add('centers','Obras y centros','Indispensable para puntos',$centersVisible?$centers->isNotEmpty():null,$centersVisible?$centers->count().' centros activos dentro de tu alcance.':'Centros fuera de tu alcance o función deshabilitada.',$centersVisible?route('labor.flow.centers',$org):null);
  $coveredCenters=collect($centerRows)->where('done',true)->count();
  $add('points','Puntos y placas','Indispensable para QR / terminal',$centersVisible?($centers->isNotEmpty()&&$coveredCenters===$centers->count()):null,$centersVisible?"$coveredCenters de ".$centers->count().' centros con al menos un punto activo y placa vigente. Consulta cada obra.':'Solicita revisión de puntos y placas al responsable.',$centersVisible?route('labor.flow.centers',$org):null);
  $employeeView=$domain->allows($user,$o,'employee.view');$periods=$employeeView?$table('employments')->where('status','confirmed')->get()->filter(function($p){$today=CarbonImmutable::now($p->calendar_timezone)->toDateString();return $p->starts_on<=$today&&(!$p->ends_on||$p->ends_on>=$today);}):collect();
  $add('workers','Trabajadores y relaciones','Indispensable',$employeeView?$periods->isNotEmpty():null,$employeeView?$periods->count().' relaciones vigentes. La cuenta personal no es obligatoria para captura asistida.':'Expedientes fuera de tu alcance.',$employeeView?route('labor.navigation.open',[$org,'employees']):null);
  $assignVisible=$employeeView&&$centersVisible&&$has('centers.manage');$assigned=0;
  foreach($periods as $period){$allowed=null;if($assignVisible){$allowed=false;$policy=$table('labor_center_policies')->where('employment_id',$period->id)->whereNull('closed_at')->first();$today=CarbonImmutable::now($period->calendar_timezone)->toDateString();foreach($centers->where('employer_entity_id',$period->employer_entity_id) as $center){if($policy&&($policy->mode==='any_active'||$table('labor_center_assignments')->where('employment_id',$period->id)->where('center_id',$center->id)->whereNull('revoked_at')->where('starts_on','<=',$today)->where(fn($q)=>$q->whereNull('ends_on')->orWhere('ends_on','>=',$today))->exists())){$allowed=true;break;}}if($allowed)$assigned++;}
   $schedule=null;if(config('attendance.schedules_enabled')&&ScheduleAccess::allows($user,$org,'schedules.view',$period)){$today=CarbonImmutable::now($period->calendar_timezone)->toDateString();$schedule=$table('labor_schedule_assignments')->where('employment_id',$period->id)->whereNull('superseded_at')->whereNotNull('version_id')->where('valid_from','<=',$today)->where(fn($q)=>$q->whereNull('valid_until')->orWhere('valid_until','>',$today))->exists();}
   $people[]=['name'=>$table('employees')->where('id',$period->employee_id)->value('display_name'),'center'=>$allowed,'schedule'=>$schedule];
  }
  $add('assignments','Asignaciones de centros','Según modalidad',$assignVisible?($periods->isNotEmpty()&&$assigned===$periods->count()):null,$assignVisible?"$assigned de ".$periods->count().' relaciones con acceso vigente a algún centro autorizado. El horario se revisa por separado.':'No se puede evaluar la asignación completa con tus facultades actuales.',$assignVisible?route('labor.flow.centers',$org):null);
  $bindingVisible=config('attendance.binding_enabled')&&($has('binding.manage')||$has('binding.configure'));
  $binding=$bindingVisible?LaborBinding::policy($org):null;
  $add('methods','Métodos de checado','Según modalidad',$bindingVisible?true:null,$bindingVisible?'Vinculación personal: '.(['simple'=>'supervisada simple','numeric'=>'coincidencia numérica','automatic'=>'automática'][$binding->mode]??$binding->mode).'. Esto no confirma que cada navegador esté vinculado. La captura asistida no exige navegador personal.':'Consulta con el responsable si se utilizará navegador personal o captura asistida.',$bindingVisible?route('labor.flow.binding.queue',$org):null);
  $geoCenters=config('attendance.geolocation_enabled')?$table('labor_centers')->where('status','active')->get()->filter(fn($c)=>LaborControl::authority($user,$org,'geo.configure',$c->employer_entity_id,$c->id)):collect();
  $geoVisible=$geoVisible||$geoCenters->isNotEmpty();if($geoVisible)$geoPolicy=LaborGeolocation::policy($org);$required=$geoPolicy?->mode==='required';$missingGeo=0;$geoPointCount=0;
  if($geoVisible&&$required)foreach($geoCenters as $c){$points=$table('labor_points')->where('center_id',$c->id)->where('status','active')->get();foreach($points as $point){$geoPointCount++;$circle=LaborGeolocation::circle($org,$c->id,$point->id);if(!$circle||$circle->radius<$geoPolicy->min_radius||$circle->radius>$geoPolicy->max_radius)$missingGeo++;}}
  $add('geo','Geolocalización',$required?'Exigida por política':'Condicional',$geoVisible?(!$required||($geoPointCount>0&&$missingGeo===0)):null,$geoVisible?($required?($geoCenters->isEmpty()?'Sin alcance para evaluar las geocercas: solicita revisión al responsable.':"$geoPointCount puntos evaluados; $missingGeo requieren configurar o revisar su geocerca. Verifica radio y precisión antes de operar."):'La política no exige ubicación. No se solicita GPS para elegir zona horaria.'):'La política geográfica no es visible con tus facultades.',$geoVisible?route('labor.flow.geo',$org):null);
  $terminalRows=config('attendance.terminals_enabled')?$table('labor_terminals')->where('owner_user_id',$user->id)->whereNull('revoked_at')->get()->filter(fn($t)=>LaborControl::authority($user,$org,'terminal.operate',$t->employer_entity_id,$t->center_id)):collect();
  $terminalVisible=config('attendance.terminals_enabled')&&($has('terminal.operate')||$terminalRows->isNotEmpty());$terminals=$terminalRows->filter(fn($t)=>CarbonImmutable::parse($t->expires_at)->isFuture())->count();
  $add('terminals','Terminales','Opcional',$terminalVisible?$terminals>0:null,$terminalVisible?"$terminals terminales propias sin revocar y dentro de su vigencia. Comprueba en la terminal el lugar y su placa antes de operar.":'Opcional: requiere facultades y activación propias. No bloquea el checado personal.',$terminalVisible?route('labor.flow.terminal.index',$org):null);
  $portable=$terminalRows->where('mode','portable')->filter(fn($t)=>LaborControl::authority($user,$org,'terminal.offline.prepare',$t->employer_entity_id,$t->center_id));
  $offlineVisible=config('attendance.offline_enabled')&&($has('terminal.offline.prepare')||$portable->isNotEmpty());
  $packages=$offlineVisible?$table('labor_offline_authorizations')->where('actor_user_id',$user->id)->whereIn('terminal_id',$portable->pluck('id'))->where('expires_at','>',now())->whereNotIn('id',$table('labor_offline_revocations')->select('authorization_id'))->count():0;
  $add('offline','Captura offline','Opcional',$offlineVisible?$packages>0:null,$offlineVisible?"$packages paquetes propios preparados, no revocados y dentro de su vigencia. La descarga, disponibilidad en el dispositivo y sincronización deben comprobarse en la terminal.":'Opcional: requiere preparación autorizada en una terminal portátil. No bloquea otros métodos.',$offlineVisible?route('labor.flow.terminal.index',$org):null);
  $visible=collect($steps)->whereNotNull('done');$core=$visible->where('kind','!=','Opcional');$complete=$core->isNotEmpty()&&$core->every(fn($s)=>$s['done'])&&$visible->count()===count($steps);
  return ['steps'=>$steps,'done'=>$visible->where('done',true)->count(),'visible'=>$visible->count(),'complete'=>$complete,'centers'=>$centerRows,'people'=>$people];
 }
}
