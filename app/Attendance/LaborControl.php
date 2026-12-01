<?php
namespace App\Attendance;
use App\Models\{User,Organization};
use Illuminate\Support\Facades\DB;
use Carbon\CarbonImmutable;

/** Shared checks. No implicit authority from commercial roles or super-admin. */
final class LaborControl {
 public const CAPS=[...\App\Attendance\Security\Authorization::MANAGEMENT,'terminal.offline.prepare','terminal.offline.recover',...\App\Attendance\Incidents\IncidentAccess::CAPS,...\App\Attendance\Journeys\JourneyAccess::CAPS,...LaborTerminals::CAPS,...LaborGeolocation::CAPS,...\App\Attendance\Schedules\ScheduleAccess::CAPS,'privacy.manage','binding.manage','binding.configure','centers.manage','attendance.review','authority.delegate','access.manage',...LaborPolicy::CAPABILITIES];
 public static function enabled(int $org,string $flag='privacy_enabled'): void {
  abort_unless(LaborPolicy::enabled() && EmployeeAccessFeature::allows($org) && config('attendance.'.$flag,false)===true,404);
  abort_unless(Organization::withoutGlobalScope('tenant')->whereKey($org)->where('is_active',true)->exists(),403);
 }
 public static function actor(User $user,bool $lock=false): User {
  $q=User::whereKey($user->id); if($lock)$q->lockForUpdate();
  $u=$q->firstOrFail(); abort_unless($u->is_active&&!$u->activation_pending,403); return $u;
 }
 public static function row(string $table,int $org,int $id,bool $lock=true): object {
  $q=DB::table($table)->where('organization_id',$org)->where('id',$id);if($lock)$q->lockForUpdate();
  $r=$q->first();abort_unless($r,404);return $r;
 }
 public static function audit(int $org,int $actor,string $action,int $subject,array $detail=[]): void {
  DB::table('labor_control_events')->insert(['organization_id'=>$org,'actor_user_id'=>$actor,'action'=>$action,'subject_id'=>$subject,'detail'=>json_encode($detail,JSON_THROW_ON_ERROR),'created_at'=>now()]);
 }
 public static function live(object $a,bool $lock=false,array $visited=[]): bool {
  return \App\Attendance\Security\Authorization::live($a,$lock,$visited);
 }
 public static function authority(User $u,int $org,string $cap,?int $employer=null,?int $center=null,?int $employee=null,bool $lock=false,?int $employment=null): ?object {
  if(!config('attendance.privacy_enabled',false)||!LaborPolicy::enabled()||!EmployeeAccessFeature::allows($org))return null;
  $lock=$lock || DB::transactionLevel()>0;
  $u=self::actor($u);if($u->is_super_admin||$u->internal_role!==null)return null;
  if(!Organization::withoutGlobalScope('tenant')->whereKey($org)->where('is_active',true)->exists())return null;
  $q=DB::table('labor_authorities')->where('organization_id',$org)->where('user_id',$u->id)->where('capability',$cap)->orderBy('id');
  if($lock)$q->sharedLock();
  foreach($q->get() as $a) {
   if(($a->employer_entity_id && (int)$a->employer_entity_id!==$employer)||($a->center_id && (int)$a->center_id!==$center)||($a->employee_id && (int)$a->employee_id!==$employee))continue;
   if(!empty($a->employment_id)&&(int)$a->employment_id!==$employment)continue;
   if(self::live($a,$lock))return $a;
  }
  return null;
 }
 public static function require(User $u,int $org,string $cap,?int $employer=null,?int $center=null,?int $employee=null,?int $employment=null): object {
  $a=self::authority($u,$org,$cap,$employer,$center,$employee,true,$employment);
  abort_unless($a,403,'Falta una facultad laboral vigente para esta operación y su alcance. Solicita al responsable su revisión.');return $a;
 }
 public static function own(User $user,int $org,bool $active=false,bool $lock=true): array {
  self::enabled($org);$u=self::actor($user,$lock);
  $grant=DB::table('employee_access_grants')->where('organization_id',$org)->where('user_id',$u->id);
  if($lock)$grant->lockForUpdate();$g=$grant->first();
  abort_unless($g&&$g->accepted_at&&in_array($g->status,$active?['active']:['active','historical']),403,'Tu acceso laboral requiere revisión. Tus otros accesos no cambian.');
  $q=DB::table('employee_account_links')->where('organization_id',$org)->where('user_id',$u->id)->where('status','accepted');
  if($lock)$q->lockForUpdate();$l=$q->first();abort_unless($l&&$l->grant_id===$g->id&&(int)$g->accepted_revision<=(int)$l->accepted_grant_revision,403,'Falta una asociación aceptada con tu expediente.');
  $i=self::row('employee_access_identifiers',$org,$l->identifier_id,$lock);
  abort_unless($i->status==='linked'&&(int)$i->user_id===$u->id,403);
  $e=self::row('employees',$org,$l->employee_id,$lock);
  if($active)abort_unless($e->status==='open',403,'El expediente está archivado. Solicita revisión al responsable.');
  return [$u,$g,$l,$e];
 }
 public static function period(int $org,int $employee,int $id,bool $active=true): object {
  $p=self::row('employments',$org,$id);abort_unless((int)$p->employee_id===$employee,403);
  if($active) {
   $today=CarbonImmutable::now($p->calendar_timezone)->toDateString();
   abort_unless($p->status==='confirmed'&&$p->starts_on<=$today&&(!$p->ends_on||$p->ends_on>=$today),403,'La relación no está vigente. Reporta la incidencia al responsable; esto no registra una ausencia.');
  }
  return $p;
 }
 public static function navigation(User $u):array {
  if(!config('attendance.privacy_enabled',false)||!LaborPolicy::enabled()||!$u->is_active||$u->activation_pending||$u->is_super_admin||$u->internal_role!==null)return [];
  $groups=DB::table('labor_authorities')->where('user_id',$u->id)->whereNull('revoked_at')->get()->filter(fn($a)=>self::live($a))->groupBy('organization_id');
  $out=[];foreach($groups as $org=>$rows){
   if(!EmployeeAccessFeature::allows((int)$org))continue;
   $o=Organization::withoutGlobalScope('tenant')->whereKey($org)->where('is_active',true)->first();if(!$o)continue;
   $caps=$rows->pluck('capability')->all();
   $route=in_array('binding.manage',$caps,true)&&config('attendance.binding_enabled')?'labor.flow.binding.queue':((in_array('centers.manage',$caps,true)||in_array('privacy.manage',$caps,true))&&config('attendance.centers_enabled')?'labor.flow.centers':'labor.flow.authorities');
   $out[]=['organization'=>$o->name,'org'=>(int)$org,'route'=>$route,'terminals'=>config('attendance.terminals_enabled')&&count(array_intersect($caps,LaborTerminals::CAPS))>0,'geo'=>config('attendance.geolocation_enabled')&&count(array_intersect($caps,LaborGeolocation::CAPS))>0,'incidents'=>config('attendance.incidents_enabled')&&count(array_intersect($caps,\App\Attendance\Incidents\IncidentAccess::CAPS))>0,'journeys'=>config('attendance.journeys_enabled')&&count(array_intersect($caps,\App\Attendance\Journeys\JourneyAccess::CAPS))>0,'schedules'=>config('attendance.schedules_enabled')&&count(array_intersect($caps,\App\Attendance\Schedules\ScheduleAccess::CAPS))>0,'centers'=>config('attendance.centers_enabled')&&(in_array('centers.manage',$caps,true)||in_array('privacy.manage',$caps,true))];
  }return $out;
 }
}
