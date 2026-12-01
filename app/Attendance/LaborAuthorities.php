<?php
namespace App\Attendance;
use App\Models\User;
use Illuminate\Support\Facades\{DB,Validator};
use Illuminate\Validation\Rule;
final class LaborAuthorities {
 public function grant(User $actor,int $org,array $data): int {
  LaborControl::enabled($org);
  $d=Validator::make($data,['user_id'=>'required|integer','capability'=>['required',Rule::in(LaborControl::CAPS)],
   'employer_entity_id'=>'nullable|integer','center_id'=>'nullable|integer','employee_id'=>'nullable|integer','employment_id'=>'nullable|integer',
   'expires_at'=>'present|nullable|date|after:now','verified_reference'=>'required|string|min:8|max:160','parent_id'=>'nullable|integer'])->validate();
  abort_if($d['expires_at']===null&&($data['expiry_mode']??null)!=='indefinite',422,'Selecciona expresamente la vigencia indefinida.');
  return DB::transaction(function()use($actor,$org,$d){
   $u=LaborControl::actor($actor,true);$beneficiary=User::findOrFail($d['user_id']);
   abort_unless($beneficiary->id!==$u->id&&$beneficiary->is_active&&!$beneficiary->activation_pending&&!$beneficiary->is_super_admin&&$beneficiary->internal_role===null,403);
   $this->validateScope($org,$d);
   if(!empty($d['parent_id'])) {
    $p=LaborControl::row('labor_authorities',$org,(int)$d['parent_id']);
    abort_unless((int)$p->user_id===$u->id&&$p->capability===$d['capability']&&LaborControl::live($p,true),403);
    LaborControl::require($u,$org,'authority.delegate',isset($d['employer_entity_id'])?(int)$d['employer_entity_id']:null,isset($d['center_id'])?(int)$d['center_id']:null,isset($d['employee_id'])?(int)$d['employee_id']:null,isset($d['employment_id'])?(int)$d['employment_id']:null);
    foreach(['employer_entity_id','center_id','employee_id','employment_id'] as $k)abort_if($p->$k && (int)($d[$k]??0)!==(int)$p->$k,403);
    $end=\App\Attendance\Security\Authorization::until($p);abort_if($end!==null&&($d['expires_at']===null||strtotime($d['expires_at'])>strtotime($end)),403);
   } else {
    $op=DB::table('labor_onboarding_operators')->where('organization_id',$org)->where('user_id',$u->id)->whereNull('revoked_at')->where('expires_at','>',now())->lockForUpdate()->first();
    abort_unless($op,403,'La verificación inicial requiere un operador de incorporación habilitado distinto del beneficiario.');
   }
   $d['expires_at']=$d['expires_at']===null?null:\Carbon\CarbonImmutable::parse($d['expires_at'])->utc();
   $id=DB::table('labor_authorities')->insertGetId($d+['organization_id'=>$org,'granted_by'=>$u->id,'created_at'=>now()]);
   LaborControl::audit($org,$u->id,'authority.granted',$id,['capability'=>$d['capability'],'parent_id'=>$d['parent_id']??null]);return $id;
  },3);
 }
 public function validateScope(int $org,array $d):void {
  if(in_array($d['capability'],\App\Attendance\Security\Authorization::MANAGEMENT,true))abort_if(!empty($d['employer_entity_id'])||!empty($d['center_id'])||!empty($d['employee_id'])||!empty($d['employment_id']),422,'La gestión de perfiles requiere ámbito organizacional.');
  if(!empty($d['employment_id'])){$p=LaborControl::row('employments',$org,(int)$d['employment_id'],false);abort_unless((int)($d['employee_id']??0)===(int)$p->employee_id&&(int)($d['employer_entity_id']??0)===(int)$p->employer_entity_id&&empty($d['center_id']),422,'La relación no coincide con el ámbito.');}
  if(in_array($d['capability'],['geo.configure','terminal.operate','terminal.offline.prepare']))abort_if(!empty($d['employee_id']),422,'Esta facultad de configuración se limita por centro o patronal, no por trabajador.');
  if($d['capability']==='geo.policy')abort_if(!empty($d['center_id'])||!empty($d['employee_id'])||!empty($d['employer_entity_id']),422,'La política geográfica requiere alcance organizacional.');
  if(str_starts_with($d['capability'],'schedules.')){
   abort_if(!empty($d['center_id']),422,'Los horarios afectan la relación completa; no se delegan por centro.');
   if(in_array($d['capability'],['schedules.manage','schedules.policy']))abort_if(!empty($d['employee_id'])||!empty($d['employer_entity_id']),422,'Esta facultad requiere alcance organizacional.');
  }
  if(in_array($d['capability'],['adjustments.resolve','attendance.state.correct']))abort_if(!empty($d['center_id']),422,'Resolver o corregir requiere alcance completo de relación; no se delega por centro.');
  if(str_starts_with($d['capability'],'journeys.'))abort_if(!empty($d['center_id']),422,'Las jornadas completas no se delegan por centro.');
   foreach(['employer_entity_id'=>'employer_entities','employee_id'=>'employees','center_id'=>'labor_centers'] as $k=>$t)if(!empty($d[$k]))abort_unless(\App\Attendance\Security\Authorization::read($t,$org,(int)$d[$k],DB::transactionLevel()>0),404);
   if(!empty($d['center_id'])) {
    $c=\App\Attendance\Security\Authorization::read('labor_centers',$org,(int)$d['center_id'],DB::transactionLevel()>0);
    abort_unless(!empty($d['employer_entity_id'])&&(int)$d['employer_entity_id']===(int)$c->employer_entity_id,422);
   }
 }
 public function revoke(User $actor,int $org,int $id): void {
  LaborControl::enabled($org);
  DB::transaction(function()use($actor,$org,$id){
   LaborControl::actor($actor,true);
   $a=LaborControl::row('labor_authorities',$org,$id);
   // Self-revocation is allowed; revoking another requires its grantor plus live delegation authority.
   if((int)$a->user_id!==$actor->id) {
    abort_unless((int)$a->granted_by===$actor->id,403);
    $op=DB::table('labor_onboarding_operators')->where('organization_id',$org)->where('user_id',$actor->id)->whereNull('revoked_at')->where('expires_at','>',now())->lockForUpdate()->exists();
    if(!$op)LaborControl::require($actor,$org,'authority.delegate',$a->employer_entity_id,$a->center_id,$a->employee_id,$a->employment_id);
   }
   if(!$a->revoked_at) {
    DB::table('labor_authorities')->where('id',$id)->update(['revoked_at'=>now(),'revoked_by'=>$actor->id]);
    LaborControl::audit($org,$actor->id,'authority.revoked',$id);
   }
  },3);
 }
}
