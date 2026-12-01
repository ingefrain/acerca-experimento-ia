<?php
namespace App\Attendance\Security;
use App\Attendance\{LaborControl,LaborPolicy,EmployeeAccessFeature};
use App\Models\User;
use Carbon\CarbonImmutable as Time;
use Illuminate\Support\Facades\DB;
final class Authorization {
 public const MANAGEMENT=['authority.profiles.manage','authority.memberships.manage','authority.access.view'];
 public static function read(string $table,int $org,int $id,bool $lock=false):?object {$q=DB::table($table)->where('organization_id',$org)->where('id',$id);if($lock)$q->sharedLock();return $q->first();}
 public static function window(object $r):bool {return empty($r->revoked_at)&&(!isset($r->starts_at)||Time::parse($r->starts_at)->lte(now()))&&($r->expires_at===null||Time::parse($r->expires_at)->gt(now()));}
 public static function member(int $org,int $user,bool $lock=false):bool {$q=DB::table('organization_user')->where('organization_id',$org)->where('user_id',$user)->where('is_active',true);if($lock)$q->sharedLock();return $q->first()!==null;}
 public static function live(object $a,bool $lock=false,array $visited=[]):bool {$memo=[];return self::liveNode($a,$lock,$visited,$memo);}
 private static function liveNode(object $a,bool $lock,array $visited,array &$memo):bool {
  if(count($visited)>=128||in_array((int)$a->id,$visited,true)||!self::window($a))return false;if(isset($memo[$a->id]))return true;$visited[]=(int)$a->id;
  if(!empty($a->parent_id)){ $p=self::read('labor_authorities',(int)$a->organization_id,(int)$a->parent_id,$lock);if(!$p||$p->capability!==$a->capability||!self::liveNode($p,$lock,$visited,$memo))return false; }
  if(($a->origin_kind??'individual_legacy')!=='profile_projection')return $memo[$a->id]=true;
  $u=User::whereKey($a->user_id);if($lock)$u->sharedLock();$u=$u->first();if(!$u||!$u->is_active||$u->activation_pending||$u->is_super_admin||$u->internal_role!==null||!self::member($a->organization_id,$u->id,$lock))return false;
  $s=DB::table('labor_authority_sources')->where('organization_id',$a->organization_id)->where('authority_id',$a->id)->first();if(!$s)return false;
  $as=self::read('labor_profile_assignments',$a->organization_id,$s->assignment_id,$lock);if(!$as||!self::window($as))return false;
  foreach(['employer_entity_id','center_id','employee_id','employment_id'] as $k)if(($a->$k??null)!==($as->$k??null))return false;
  $issued=self::read('labor_security_profile_versions',$a->organization_id,$s->issued_profile_version_id);if(!$issued||$issued->profile_id!==$as->profile_id)return false;
  $p=self::read('labor_security_profiles',$a->organization_id,$as->profile_id,$lock);if(!$p||$p->status!=='active'||!DB::table('labor_security_profile_capabilities')->where('organization_id',$a->organization_id)->where('version_id',$p->current_version_id)->where('capability',$a->capability)->exists())return false;
  if($as->user_id){if((int)$as->user_id!==$u->id||$s->membership_id!==null)return false;}
  else {$m=$s->membership_id?self::read('labor_security_memberships',$a->organization_id,$s->membership_id,$lock):null;$g=self::read('labor_security_groups',$a->organization_id,$as->group_id,$lock);if(!$m||!$g||$g->status!=='active'||$m->group_id!==$as->group_id||(int)$m->user_id!==$u->id||!self::window($m))return false;}
  $deps=DB::table('labor_authority_dependencies')->where('organization_id',$a->organization_id)->where('source_id',$s->id)->orderBy('origin_authority_id')->get();
  if($s->origin_mode==='delegated'&&($deps->count()!==2||$deps->pluck('kind')->unique()->count()!==2))return false;
  if($s->origin_mode==='root'&&(!$s->root_operator_id||$deps->isNotEmpty()))return false;
  foreach($deps as $d){$origin=self::read('labor_authorities',$a->organization_id,$d->origin_authority_id,$lock);if(!$origin)return false;$grantor=User::whereKey($origin->user_id);if($lock)$grantor->sharedLock();$grantor=$grantor->first();if(!$grantor||!$grantor->is_active||$grantor->activation_pending||!self::member($a->organization_id,$origin->user_id,$lock))return false;if($origin->capability!==($d->kind==='delegation'?'authority.delegate':$a->capability)||!self::covers($origin,$as)||!self::liveNode($origin,$lock,$visited,$memo))return false;}
  return $memo[$a->id]=true;
 }
 public static function covers(object $origin,object $scope):bool {foreach(['employer_entity_id','center_id','employee_id','employment_id'] as $k)if(!empty($origin->$k)&&(int)$origin->$k!==(int)($scope->$k??0))return false;return true;}
 public static function until(object $a,array $seen=[]):?string {$memo=[];return self::untilNode($a,$seen,$memo);}
 private static function untilNode(object $a,array $seen,array &$memo):?string {
  if(in_array((int)$a->id,$seen,true)||count($seen)>128)abort(409,'Dependencia circular.');if(array_key_exists($a->id,$memo))return $memo[$a->id];$seen[]=(int)$a->id;$ends=[$a->expires_at];
  if($a->parent_id){$p=self::read('labor_authorities',$a->organization_id,$a->parent_id);abort_unless($p,409);$ends[]=self::untilNode($p,$seen,$memo);}
  if(($a->origin_kind??'')==='profile_projection'){$s=DB::table('labor_authority_sources')->where('organization_id',$a->organization_id)->where('authority_id',$a->id)->first();abort_unless($s,409);$as=self::read('labor_profile_assignments',$a->organization_id,$s->assignment_id);$ends[]=$as->expires_at;if($s->membership_id)$ends[]=self::read('labor_security_memberships',$a->organization_id,$s->membership_id)->expires_at;foreach(DB::table('labor_authority_dependencies')->where('source_id',$s->id)->where('organization_id',$a->organization_id)->get() as $d)$ends[]=self::untilNode(self::read('labor_authorities',$a->organization_id,$d->origin_authority_id),$seen,$memo);}
  $ends=array_values(array_filter($ends,fn($x)=>$x!==null));return $memo[$a->id]=$ends?collect($ends)->map(fn($x)=>Time::parse($x)->utc())->sort()->first()->format('Y-m-d H:i:s'):null;
 }
 public static function proof(object $a,array $seen=[]):array {$memo=[];return self::proofNode($a,$seen,$memo);}
 private static function proofNode(object $a,array $seen,array &$memo):array {
  abort_if(in_array((int)$a->id,$seen,true)||count($seen)>128,409);if(isset($memo[$a->id]))return ['authority_id'=>$a->id,'reference'=>true];$memo[$a->id]=true;$seen[]=(int)$a->id;$proof=['authority_id'=>$a->id,'kind'=>$a->origin_kind??'individual_legacy','capability'=>$a->capability,'user_id'=>$a->user_id,'organization_id'=>$a->organization_id,'scope'=>array_intersect_key((array)$a,array_flip(['employer_entity_id','center_id','employee_id','employment_id'])),'expires_at'=>$a->expires_at,'parents'=>[]];
  if($a->parent_id)$proof['parents'][]=self::proofNode(self::read('labor_authorities',$a->organization_id,$a->parent_id),$seen,$memo);
  if(($a->origin_kind??'')==='profile_projection'){$s=DB::table('labor_authority_sources')->where('organization_id',$a->organization_id)->where('authority_id',$a->id)->first();abort_unless($s,403);$as=self::read('labor_profile_assignments',$a->organization_id,$s->assignment_id);$p=self::read('labor_security_profiles',$a->organization_id,$as->profile_id);$proof+=['source_id'=>$s->id,'assignment_id'=>$as->id,'membership_id'=>$s->membership_id,'profile_id'=>$p->id,'version_id'=>$p->current_version_id,'issued_version_id'=>$s->issued_profile_version_id,'origin_mode'=>$s->origin_mode,'root_operator_id'=>$s->root_operator_id,'issued_change_id'=>$s->issued_change_id,'assignment_starts_at'=>$as->starts_at,'assignment_expires_at'=>$as->expires_at,'profile_name'=>self::read('labor_security_profile_versions',$a->organization_id,$p->current_version_id)->name_snapshot];foreach(DB::table('labor_authority_dependencies')->where('source_id',$s->id)->where('organization_id',$a->organization_id)->get() as $d)$proof['parents'][]=self::proofNode(self::read('labor_authorities',$a->organization_id,$d->origin_authority_id),$seen,$memo);}
  return $proof;
 }
 /** Record only successful mutations, inside their transaction; never access checks or GETs. */
 public static function record(User $actor,int $org,object $authority,string $resource,int $id,?string $uuid=null):void {
  // The 91→94 rehearsal creates historical fixtures before the additive schema exists.
  if(!property_exists($authority,'origin_kind'))return;
  abort_unless(DB::transactionLevel()>0 && (int)$authority->organization_id===$org,409);
  $proof=self::proof($authority);$json=\App\Attendance\Schedules\ScheduleDefinition::json($proof);
  DB::table('labor_authorization_decisions')->insert(['organization_id'=>$org,'operation_uuid'=>$uuid??(string)\Illuminate\Support\Str::uuid(),'actor_user_id'=>$actor->id,'resource_type'=>$resource,'resource_id'=>$id,'capability'=>$authority->capability,'scope_json'=>json_encode($proof['scope']),'source_kind'=>$proof['kind'],'authority_id'=>$authority->id,'decision_json'=>$json,'snapshot_hash'=>hash('sha256',$json),'occurred_at'=>now()]);
 }
 public static function recordCapability(User $actor,int $org,string $cap,string $resource,int $id,?object $period=null,?int $center=null,?string $uuid=null):void {
  $a=LaborControl::require($actor,$org,$cap,$period?->employer_entity_id,$center,$period?->employee_id,$period?->id);
  self::record($actor,$org,$a,$resource,$id,$uuid);
 }
 public static function legacy(User $u,int $org,string $cap):bool {
  if(!EmployeeAccessFeature::allows($org)||!$u->is_active||$u->activation_pending||$u->is_super_admin||$u->internal_role!==null||!DB::table('organizations')->where('id',$org)->where('is_active',true)->exists())return false;
  if(!DB::table('organization_user')->where('organization_id',$org)->where('user_id',$u->id)->where('is_active',true)->whereIn('role',['organization_admin','organization_editor','organization_viewer'])->exists())return false;
  $m=DB::table('employee_access_managers')->where('organization_id',$org)->where('user_id',$u->id)->whereNull('revoked_at')->first();if(!$m)return false;
  if($cap==='access.manage')return true;
  return LaborPolicy::enabled()&&in_array($cap,LaborPolicy::CAPABILITIES,true)&&DB::table('labor_management_permissions')->where('organization_id',$org)->where('manager_user_id',$u->id)->where('capability',$cap)->where('scope_type','organization')->whereNull('revoked_at')->where('manager_authorized_at',$m->authorized_at)->exists();
 }
 public static function allows(User $u,int $org,string $cap):bool {return LaborControl::authority($u,$org,$cap)!==null||self::legacy($u,$org,$cap);}
}
