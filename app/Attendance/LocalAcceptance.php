<?php
namespace App\Attendance;
use App\Models\{User,Organization};
use Illuminate\Support\Facades\DB;
/** Explicit private local launcher only. Never inferred from a commercial role. */
final class LocalAcceptance {
 public static function enabled():bool {
  if(config('acceptance.enabled')!==true||!app()->environment('local')||config('database.default')!=='sqlite'||!is_string(config('acceptance.manifest'))||!is_file(config('acceptance.manifest'))||!in_array(parse_url(config('app.url'),PHP_URL_HOST),['localhost','127.0.0.1'],true))return false;
  $m=json_decode(file_get_contents(config('acceptance.manifest')),true);return is_array($m)&&($m['purpose']??null)==='acerca-local-acceptance-v1'&&in_array($m['kind']??null,['owner','verification'],true)&&($m['database']??null)===config('database.connections.sqlite.database')&&($m['port']??null)===parse_url(config('app.url'),PHP_URL_PORT);
 }
 public static function operator(?User $u):bool{return self::enabled()&&$u&&$u->is_active&&!$u->activation_pending&&(int)config('acceptance.operator_id')===$u->id;}
 public static function enableEvaluation(\App\Models\User $actor,int $org):void {
  self::requireOperator($actor);
  \Illuminate\Support\Facades\DB::transaction(function()use($actor,$org){
   self::requireOperator($actor);self::owned($org);\Illuminate\Support\Facades\DB::table('organizations')->where('id',$org)->lockForUpdate()->first();
   if(in_array($org,self::organizations(),true))return;
   LaborControl::audit($org,$actor->id,'acceptance.enabled',$org);
   \Illuminate\Support\Facades\DB::table('labor_onboarding_operators')->insert(['organization_id'=>$org,'user_id'=>$actor->id,'expires_at'=>now()->addDays(30)]);
  },3);
 }
 public static function contextEnabled(\App\Models\User $u,?int $org):bool {
  if(!$org||!self::enabled()||!$u->is_active||$u->activation_pending||!in_array($org,self::organizations(),true))return false;
  return self::operator($u)||$u->organizations()->withoutGlobalScope('tenant')->whereKey($org)->wherePivot('is_active',true)->exists();
 }
 public static function organizations():array{return self::enabled()?DB::table('labor_control_events')->where('action','acceptance.enabled')->distinct()->pluck('organization_id')->map(fn($id)=>(int)$id)->all():[];}
 public static function requireOperator(User $u):void{abort_unless(self::operator($u),404);LaborControl::actor($u,true);}
 public static function owned(int $id):Organization{$o=Organization::withoutGlobalScope('tenant')->findOrFail($id);abort_unless(DB::table('labor_control_events')->where('organization_id',$id)->where('action','acceptance.created')->exists(),403);return $o;}
}
