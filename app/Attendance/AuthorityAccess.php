<?php
namespace App\Attendance;
use App\Models\User;
use Illuminate\Support\Facades\{DB,Crypt};
final class AuthorityAccess {
 public static function operator(User $u,int $org):void {
  LaborControl::enabled($org);LaborControl::actor($u);
  abort_unless(DB::table('labor_onboarding_operators')->where('organization_id',$org)->where('user_id',$u->id)->whereNull('revoked_at')->where('expires_at','>',now())->exists(),403);
 }
 public static function effective(object $a,User $user):bool {return $user->is_active&&!$user->activation_pending&&!$user->is_super_admin&&$user->internal_role===null&&LaborControl::live($a);}
 public static function scopeKey(object $a):string{return implode(':',[$a->employer_entity_id??0,$a->center_id??0,$a->employee_id??0]);}
 public static function scopeLabel(int $org,object $a):string {
  $parts=[];
  if($a->employer_entity_id)$parts[]='Patronal: '.(DB::table('employer_identity_versions')->where('organization_id',$org)->where('employer_entity_id',$a->employer_entity_id)->orderByDesc('version')->value('legal_name')??'referencia '.$a->employer_entity_id);
  if($a->center_id)$parts[]='Obra: '.(DB::table('labor_centers')->where('organization_id',$org)->where('id',$a->center_id)->value('name')??'referencia '.$a->center_id);
  if($a->employee_id)$parts[]='Trabajador: referencia '.$a->employee_id;
  return $parts?implode(' · ',$parts):'Toda la organización';
 }
 public static function profile($rows):string {
  $caps=$rows->pluck('capability')->unique()->sort()->values()->all();if(!$caps)return 'Sin facultades efectivas';
  foreach(AuthorityProfiles::all() as $profile){$expected=$profile['caps'];sort($expected);if($caps===$expected)return 'Coincide con '.$profile['name'];}
  $profiles=collect(AuthorityProfiles::all())->sortByDesc(fn($p)=>count($p['caps']));
  foreach($profiles as $p)if(!array_diff($p['caps'],$caps))return 'Personalizado: incluye '.$p['name'].' + '.count(array_diff($caps,$p['caps'])).' adicionales';
  return 'Configuración personalizada · '.count($caps).' facultades';
 }
 public static function until(object $a):?string {return \App\Attendance\Security\Authorization::until($a);}
 public static function groups(int $org,User $user,$rows) {
  return $rows->groupBy(fn($a)=>self::scopeKey($a))->map(function($group)use($org,$user){$live=$group->filter(fn($a)=>self::effective($a,$user));return ['label'=>self::scopeLabel($org,$group->first()),'profile'=>self::profile($live),'rows'=>$group,'live'=>$live];});
 }
 public function plan(User $actor,int $org,array $input):array {
  self::operator($actor,$org);$p=app(AuthorityProfiles::class)->prepare($actor,$org,$input);$rows=DB::table('labor_authorities')->where('organization_id',$org)->where('user_id',$p['scope']['user_id'])->orderBy('id')->get();$new=[];$kept=[];
  foreach($p['caps'] as $cap){$cover=$rows->filter(fn($a)=>AuthorityProfiles::covers($a,$cap,$p['scope']));if($cover->isEmpty())$new[]=$cap;else $kept[$cap]=$cover->map(fn($a)=>['id'=>$a->id,'scope'=>self::scopeLabel($org,$a),'expires_at'=>$a->expires_at])->values()->all();}
  $scope=(object)array_merge(['employer_entity_id'=>null,'center_id'=>null,'employee_id'=>null],$p['scope']);
  $result=['user_id'=>(int)$p['scope']['user_id'],'scope'=>self::scopeLabel($org,$scope),'expires'=>$p['expires'],'new'=>$new,'kept'=>$kept];
  $result['fingerprint']=hash('sha256',json_encode([$result,$rows->map(fn($a)=>[(array)$a,LaborControl::live($a)])->all()],JSON_THROW_ON_ERROR));return $result;
 }
 public function preview(User $actor,int $org,array $input):array {
  $plan=$this->plan($actor,$org,$input);return ['plan'=>$plan,'token'=>Crypt::encryptString(json_encode(['actor'=>$actor->id,'org'=>$org,'until'=>now()->addMinutes(10)->timestamp,'input'=>$input,'fingerprint'=>$plan['fingerprint']],JSON_THROW_ON_ERROR))];
 }
 public function confirm(User $actor,int $org,string $token):array {
  try{$sealed=json_decode(Crypt::decryptString($token),true,flags:JSON_THROW_ON_ERROR);}catch(\Throwable $e){abort(422,'La revisión no es válida. Revisa de nuevo el efecto.');}
  abort_unless(($sealed['actor']??null)===$actor->id&&($sealed['org']??null)===$org,403);
  abort_unless(($sealed['until']??0)>now()->timestamp,409,'La revisión venció. Revisa de nuevo el efecto.');
  return DB::transaction(function()use($actor,$org,$sealed){
   LaborControl::actor($actor,true);User::whereKey($sealed['input']['user_id'])->lockForUpdate()->firstOrFail();
   $plan=$this->plan($actor,$org,$sealed['input']);abort_unless(hash_equals($sealed['fingerprint'],$plan['fingerprint']),409,'Las concesiones cambiaron. Consulta el acceso y revisa de nuevo; no se aplicó una nueva concesión.');
   return app(AuthorityProfiles::class)->grant($actor,$org,$sealed['input']);
  },3);
 }
}
