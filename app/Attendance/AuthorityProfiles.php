<?php
namespace App\Attendance;
use App\Models\User;
use Illuminate\Support\Facades\{DB,Validator};
use Illuminate\Validation\Rule;
/** Presentation presets only. Every individual grant still uses LaborAuthorities. */
final class AuthorityProfiles {
 public static function labels():array {return [
 'authority.access.view'=>['Consultar accesos','Consultar perfiles, integrantes y fuentes laborales.'],
 'authority.profiles.manage'=>['Administrar perfiles','Crear y modificar perfiles sin otorgar facultades ajenas.'],
 'authority.memberships.manage'=>['Administrar integrantes','Asignar y retirar perfiles dentro de la propia autoridad.'],
 'employee.view'=>['Consultar empleados','Consultar expedientes dentro del alcance autorizado.'],
 'employee.create'=>['Incorporar empleados','Crear expedientes laborales.'],
 'employee.edit'=>['Editar empleados','Actualizar datos del expediente.'],
 'employer.view'=>['Consultar entidades patronales','Ver entidades patronales autorizadas.'],
 'employer.manage'=>['Administrar entidades patronales','Crear y actualizar su identidad.'],
 'employment.create'=>['Crear relaciones laborales','Incorporar relaciones al expediente.'],
 'employment.edit'=>['Editar relaciones laborales','Modificar condiciones y vigencias.'],
 'employment.end'=>['Finalizar relaciones laborales','Registrar la terminación explícita.'],
 'employment.rehire'=>['Reincorporar trabajadores','Abrir una nueva relación laboral.'],
 'history.view'=>['Consultar historial laboral','Revisar versiones conservadas.'],
 'account.link'=>['Asociar cuenta personal','Comprobar la asociación; requiere aceptación del titular.'],
 'privacy.manage'=>['Administrar avisos de privacidad','Preparar avisos y registrar entrega asistida.'],
 'binding.manage'=>['Supervisar vinculaciones','Revisar y autorizar solicitudes de credencial.'],
 'binding.configure'=>['Configurar vinculaciones','Elegir mecanismos de vinculación permitidos.'],
 'centers.manage'=>['Administrar obras y puntos','Gestionar obras, puntos y placas.'],
 'attendance.review'=>['Consultar marcajes','Revisar hechos y comprobantes laborales.'],
 'authority.delegate'=>['Delegar facultades','Delegar sólo facultades propias vigentes y dentro de su alcance.'],
 'access.manage'=>['Administrar accesos personales','Gestionar concesiones del portal laboral.'],
 'schedules.view'=>['Consultar horarios','Consultar programación de relaciones autorizadas.'],
 'schedules.manage'=>['Administrar horarios','Crear plantillas y versiones de la organización.'],
 'schedules.assign'=>['Asignar horarios','Asignar horarios y excepciones a relaciones autorizadas.'],
 'schedules.policy'=>['Configurar política de horarios','Cambiar parámetros generales de programación.'],
 'geo.policy'=>['Configurar política de ubicación','Definir la política de ubicación de la organización.'],
 'geo.configure'=>['Configurar ubicación de obras','Configurar ubicaciones dentro del alcance autorizado.'],
 'terminal.operate'=>['Operar terminal','Operar la terminal en los centros autorizados.'],
 'terminal.assist'=>['Asistir captura presencial','Asistir registros de trabajadores autorizados.'],
 'terminal.pin'=>['Administrar PIN de terminal','Gestionar credenciales de terminal dentro del alcance.'],
 'terminal.offline.prepare'=>['Preparar captura sin conexión','Preparar dispositivos y paquetes autorizados.'],
 'terminal.offline.recover'=>['Recuperar captura sin conexión','Recuperar evidencia; no equivale a reactivar una credencial.'],
 'journeys.view'=>['Consultar jornadas','Consultar la interpretación de relaciones completas.'],
 'journeys.calculate'=>['Procesar jornadas','Generar interpretaciones sin modificar originales.'],
 'incidents.view'=>['Consultar incidencias','Consultar incidencias del alcance autorizado.'],
 'adjustments.propose'=>['Proponer aclaraciones','Presentar propuestas; no resolverlas.'],
 'adjustments.resolve'=>['Resolver aclaraciones','Admitir o rechazar propuestas con autorización expresa.'],
 'attendance.state.correct'=>['Corregir estado operativo','Aplicar correcciones expresas sin reescribir marcajes.'],
 ];}
 public static function label(string $cap):string{return self::labels()[$cap][0]??'Facultad especializada';}
 public static function all():array {
  $team=['employee.view','employee.create','employee.edit','employer.view','employment.create','employment.edit','employment.end','employment.rehire','history.view','account.link'];
  return [
   'responsible'=>['name'=>'Responsable laboral','description'=>'Configura el equipo y la operación laboral. No incluye delegación, resolución de aclaraciones, corrección de estados ni recuperación extraordinaria.','caps'=>[...$team,'employer.manage','privacy.manage','binding.manage','binding.configure','centers.manage','attendance.review','access.manage','schedules.view','schedules.manage','schedules.assign','schedules.policy','geo.policy','geo.configure','terminal.operate','terminal.assist','terminal.pin','terminal.offline.prepare','journeys.view','journeys.calculate','incidents.view','adjustments.propose']],
   'resident'=>['name'=>'Residente de obra','description'=>'Opera una obra autorizada, prepara captura sin conexión y propone aclaraciones. Requiere patronal y obra; no resuelve incidencias ni corrige estados.','caps'=>['terminal.operate','terminal.assist','terminal.offline.prepare','geo.configure','incidents.view','adjustments.propose']],
   'hr'=>['name'=>'Recursos Humanos','description'=>'Administra empleados y relaciones laborales; asigna horarios y propone aclaraciones. No incluye resolución ni delegación.','caps'=>[...$team,'access.manage','schedules.view','schedules.assign','incidents.view','adjustments.propose']],
   'audit'=>['name'=>'Consulta y auditoría','description'=>'Consulta expedientes, historial, marcajes, horarios, jornadas e incidencias. No puede modificar ni resolver.','caps'=>['employee.view','employer.view','history.view','attendance.review','schedules.view','journeys.view','incidents.view']],
  ];
 }
 public static function eligible(int $org,int $actor) {
  return User::query()->where('is_active',true)->where('activation_pending',false)->where('is_super_admin',false)->whereNull('internal_role')->where('id','!=',$actor)->whereHas('organizations',fn($q)=>$q->withoutGlobalScope('tenant')->where('organizations.id',$org)->where('organization_user.is_active',true));
 }
 public function prepare(User $actor,int $org,array $data):array {
  LaborControl::enabled($org);LaborControl::actor($actor);
  abort_unless(DB::table('labor_onboarding_operators')->where('organization_id',$org)->where('user_id',$actor->id)->whereNull('revoked_at')->where('expires_at','>',now())->exists(),403);
  $d=Validator::make($data,['profile'=>['required',Rule::in([...array_keys(self::all()),'custom'])],'user_id'=>'required|integer','capabilities'=>'nullable|array|min:1','capabilities.*'=>['required',Rule::in(LaborControl::CAPS)],'employer_entity_id'=>'nullable|integer','center_id'=>'nullable|integer','employee_id'=>'nullable|integer','verified_reference'=>'required|string|min:8|max:160'])->validate();
  $caps=$d['profile']==='custom'?($d['capabilities']??[]):self::all()[$d['profile']]['caps'];
  if(!$caps)throw \Illuminate\Validation\ValidationException::withMessages(['capabilities'=>'Selecciona al menos una facultad.']);
  if($d['profile']==='resident'&& (empty($d['center_id'])||empty($d['employer_entity_id'])))throw \Illuminate\Validation\ValidationException::withMessages(['center_id'=>'El residente requiere una entidad patronal y una obra autorizada.']);
  $expires=AuthorityExpiry::resolve($org,$data);
  abort_unless(self::eligible($org,$actor->id)->whereKey($d['user_id'])->exists(),403,'La cuenta no es elegible en esta organización.');
  $scope=array_intersect_key($d,array_flip(['employer_entity_id','center_id','employee_id','verified_reference','user_id']));
  foreach(array_unique($caps) as $cap)app(LaborAuthorities::class)->validateScope($org,$scope+['capability'=>$cap]);
  return ['scope'=>$scope,'caps'=>array_values(array_unique($caps)),'expires'=>$expires];
 }
 public static function covers(object $a,string $cap,array $scope):bool {
  if($a->capability!==$cap||!LaborControl::live($a))return false;
  foreach(['employer_entity_id','center_id','employee_id'] as $key)if($a->$key&&(int)$a->$key!==(int)($scope[$key]??0))return false;
  return true;
 }
 public function grant(User $actor,int $org,array $data):array {
  return DB::transaction(function()use($actor,$org,$data){
   LaborControl::actor($actor,true);$p=$this->prepare($actor,$org,$data);$scope=$p['scope'];
   abort_unless(self::eligible($org,$actor->id)->whereKey($scope['user_id'])->lockForUpdate()->exists(),403);
   $existing=DB::table('labor_authorities')->where('organization_id',$org)->where('user_id',$scope['user_id'])->orderBy('id')->lockForUpdate()->get();
   $ids=[];foreach($p['caps'] as $cap){
    if($existing->contains(fn($a)=>self::covers($a,$cap,$scope)))continue;
    $ids[]=app(LaborAuthorities::class)->grant($actor,$org,$scope+['capability'=>$cap,'expires_at'=>$p['expires']]);
   }
   return $ids;
  },3);
 }
}
