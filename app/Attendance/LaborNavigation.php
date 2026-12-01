<?php
namespace App\Attendance;
use App\Models\{User,Organization};
use Illuminate\Support\Facades\DB;
final class LaborNavigation {
 public static function active(array $link):bool {
  if(parse_url($link['url'],PHP_URL_PATH)===request()->getPathInfo())return true;
  return match($link['label']){'Empleados'=>request()->routeIs('admin.labor.employee*'),'Entidades patronales'=>request()->routeIs('admin.labor.employer*'),'Invitaciones y accesos'=>request()->routeIs('admin.employee-access.*'),'Horarios'=>request()->routeIs('labor.schedules.*'),'Avisos de privacidad'=>request()->routeIs('labor.flow.privacy.*'),'Jornadas'=>request()->routeIs('labor.journeys.*'),'Incidencias'=>request()->routeIs('labor.incidents.*'),default=>false};
 }

 public static function onboarding(User $u):bool{if(LocalAcceptance::operator($u))return true;if(!LaborPolicy::enabled()||!$u->is_active||$u->activation_pending)return false;return DB::table('labor_onboarding_operators')->where('user_id',$u->id)->whereIn('organization_id',EmployeeAccessFeature::organizations())->whereNull('revoked_at')->where('expires_at','>',now())->exists();}
 public static function destinations(User $u):array {
  $out=LaborControl::navigation($u);if(!LaborPolicy::enabled()||!$u->is_active||$u->activation_pending||$u->is_super_admin||$u->internal_role!==null)return $out;
  foreach(Organization::withoutGlobalScope('tenant')->whereIn('id',EmployeeAccessFeature::organizations())->where('is_active',true)->get() as $o){if(!collect($out)->contains('org',$o->id)&&app(LaborPolicy::class)->enter($u,$o))$out[]=['org'=>$o->id,'organization'=>$o->name];}return $out;
 }
 public static function visible(User $u,?Organization $org):bool{if(self::onboarding($u))return true;if(!$org&&request()->routeIs('labor.navigation'))return self::destinations($u)!==[];return $org&&(app(LaborPolicy::class)->enter($u,$org)||collect(LaborControl::navigation($u))->contains('org',$org->id));}
 public static function groups(User $u,int $org):array{
  if(!EmployeeAccessFeature::allows($org))return [];$o=Organization::withoutGlobalScope('tenant')->find($org);if(!$o||!$o->is_active)return [];$scoped=(!$u->is_super_admin&&$u->internal_role===null&&$u->is_active&&!$u->activation_pending&&config('attendance.privacy_enabled'))?DB::table('labor_authorities')->where('organization_id',$org)->where('user_id',$u->id)->whereNull('revoked_at')->get()->filter(fn($a)=>LaborControl::live($a)):collect();$cap=fn($c)=>$scoped->contains('capability',$c);$groups=[];$add=function($group,$label,$url,$yes)use(&$groups){if($yes)$groups[$group][]=['label'=>$label,'url'=>$url];};$domain=app(LaborPolicy::class);
  $add('Equipo','Usuarios y accesos',route('labor.security.users',$org),config('attendance.security_management_enabled')&&(\App\Attendance\Security\ProfileAccess::root($u,$org)||$cap('authority.access.view')));
  $add('Equipo','Usuarios y accesos',route('labor.security.users',$org),config('attendance.security_management_enabled')&&(\App\Attendance\Security\ProfileAccess::root($u,$org)||$cap('authority.access.view')));
  $add('Equipo','Empleados',route('labor.navigation.open',[$org,'employees']),$domain->allows($u,$o,'employee.view'));$add('Equipo','Entidades patronales',route('labor.navigation.open',[$org,'employers']),$domain->allows($u,$o,'employer.view'));$add('Equipo','Invitaciones y accesos',route('labor.navigation.open',[$org,'access']),app(EmployeeAccess::class)->canManage($u,$o));
  $add('Organización','Preparar una obra',route('labor.wizard',$org),config('attendance.centers_enabled')&&$cap('centers.manage'));
  $add('Organización','Avisos de privacidad',route('labor.flow.privacy.directory',$org),config('attendance.privacy_enabled')&&$cap('privacy.manage'));
  $add('Organización','Horarios',route('labor.schedules.index',$org),config('attendance.schedules_enabled')&&($cap('schedules.manage')||$cap('schedules.assign')||$cap('schedules.view')||$cap('schedules.policy')));$add('Organización','Obras, puntos y placas',route('labor.flow.centers',$org),config('attendance.centers_enabled')&&($cap('centers.manage')||$cap('privacy.manage')));$add('Organización','Geolocalización',route('labor.flow.geo',$org),config('attendance.geolocation_enabled')&&($cap('geo.configure')||$cap('geo.policy')));
  $add('Operación','Vinculaciones',route('labor.flow.binding.queue',$org),config('attendance.binding_enabled')&&$cap('binding.manage'));$add('Operación','Terminales',route('labor.flow.terminal.index',$org),config('attendance.terminals_enabled')&&($cap('terminal.manage')||$cap('terminal.operate')));$add('Operación','Captura colectiva y offline',url('/laboral-offline/index.html#'.$org),config('attendance.offline_enabled')&&($cap('terminal.offline.prepare')||$cap('terminal.offline.recover')));
  $add('Revisión','Jornadas',route('labor.journeys.index',$org),config('attendance.journeys_enabled')&&$cap('journeys.view'));$add('Revisión','Incidencias',route('labor.incidents.index',$org),config('attendance.incidents_enabled')&&$cap('incidents.view'));$add('Revisión','Conciliación offline',route('labor.offline.review',$org),config('attendance.offline_enabled')&&$cap('adjustments.propose'));
  $add('Preferencias','Mis avisos',url('/laboral-offline/preferences.html#'.$org),config('notifications.web_push.enabled')&&count($groups)>0);$add('Preferencias','Facultades y delegaciones',route('labor.flow.authorities',$org),collect(LaborControl::navigation($u))->contains('org',$org));return $groups;
 }
}
