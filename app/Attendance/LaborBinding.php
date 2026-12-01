<?php
namespace App\Attendance;
use App\Models\User;
use Illuminate\Support\Facades\{DB,Validator,RateLimiter};
use Illuminate\Validation\Rule;
final class LaborBinding {
 public static function secret():string {return bin2hex(random_bytes(32));}
 public static function policy(int $org,bool $lock=false):object {
  $q=DB::table('labor_binding_policies')->where('organization_id',$org);if($lock)$q->lockForUpdate();
  return $q->first()??(object)['mode'=>'simple','request_minutes'=>5,'attempts'=>3,'browser_limit'=>2,'credential_days'=>90,'revision'=>0];
 }
 public function configure(User $u,int $org,array $input):void {
  LaborControl::enabled($org,'binding_enabled');
  $d=Validator::make($input,['mode'=>['required',Rule::in(['automatic','simple','numeric'])],'request_minutes'=>'required|integer|between:1,15','attempts'=>'required|integer|between:1,5','browser_limit'=>'required|integer|between:1,10','credential_days'=>'required|integer|between:1,180','revision'=>'required|integer|min:0'])->validate();
  DB::transaction(function()use($u,$org,$d){LaborControl::actor($u,true);LaborControl::require($u,$org,'binding.configure');
   // Configuration only: organization lock serializes initial policy creation; never taken by a mark.
   DB::table('organizations')->where('id',$org)->lockForUpdate()->first();
   $p=self::policy($org,true);abort_unless((int)$p->revision===(int)$d['revision'],409);
   DB::table('labor_binding_policies')->updateOrInsert(['organization_id'=>$org],array_replace($d,['revision'=>$p->revision+1]));
   LaborControl::audit($org,$u->id,'binding.policy_changed',$org,['mode'=>$d['mode']]);
  },3);
 }
 public function request(User $u,int $org,array $input):array {
  LaborControl::enabled($org,'binding_enabled');
  $d=Validator::make($input,['employment_id'=>'required|integer','center_id'=>'nullable|integer','browser_label'=>'required|string|max:80','confirm'=>'accepted','replace_credential_id'=>'nullable|integer'])->validate();
  $key='labor-binding:'.$org.':'.$u->id;
  abort_if(RateLimiter::tooManyAttempts($key,10),429,'Demasiadas solicitudes. Espera un minuto.');RateLimiter::hit($key,60);
  return DB::transaction(function()use($u,$org,$d){
   [$u,$g,$l,$e]=LaborControl::own($u,$org,true);$p=LaborControl::period($org,$e->id,(int)$d['employment_id']);
   if(!empty($d['center_id'])) {
    LaborControl::enabled($org,'centers_enabled');$c=LaborControl::row('labor_centers',$org,(int)$d['center_id']);
    abort_unless($c->status==='active'&&$c->employer_entity_id===$p->employer_entity_id,403);
   }
   if(!empty($d['replace_credential_id'])) {$old=LaborControl::row('labor_browser_credentials',$org,(int)$d['replace_credential_id']);abort_unless($old->user_id===$u->id&&$old->link_id===$l->id,403);}
   $policy=self::policy($org,true);$nonce=self::secret();$number=$policy->mode==='numeric'?(string)random_int(1000,9999):null;
   $id=DB::table('labor_binding_requests')->insertGetId(['organization_id'=>$org,'employee_id'=>$e->id,'user_id'=>$u->id,'link_id'=>$l->id,'employment_id'=>$p->id,'center_id'=>$d['center_id']??null,'mode'=>$policy->mode,'nonce_hash'=>hash('sha256',$nonce),'number_hash'=>$number?hash('sha256',hash('sha256',$nonce).':'.$number):null,'max_attempts'=>$policy->attempts,'browser_label'=>$d['browser_label'],'created_at'=>now(),'expires_at'=>now()->addMinutes($policy->request_minutes),'status'=>$policy->mode==='automatic'?'approved':'pending','replace_credential_id'=>$d['replace_credential_id']??null]);
   LaborControl::audit($org,$u->id,'binding.requested',$id,['mode'=>$policy->mode]);
   return ['request_id'=>$id,'nonce'=>$nonce,'number'=>$number,'mode'=>$policy->mode,'request_minutes'=>$policy->request_minutes];
  },3);
 }
 public function decide(User $manager,int $org,int $id,bool $approve,?string $number=null):void {
  LaborControl::enabled($org,'binding_enabled');
  $result=DB::transaction(function()use($manager,$org,$id,$approve,$number){
   LaborControl::actor($manager,true);
   $r=LaborControl::row('labor_binding_requests',$org,$id);
   abort_unless($r->user_id!==$manager->id,403,'Otro responsable debe revisar tu solicitud.');
   $p=LaborControl::row('employments',$org,$r->employment_id);
   $authority=LaborControl::require($manager,$org,'binding.manage',$p->employer_entity_id,$r->center_id,$r->employee_id,$p->id);
   abort_unless($r->status==='pending'&&strtotime($r->expires_at)>now()->timestamp,409,'La solicitud venció o ya fue atendida.');
   // Numeric comparison uses a separately delivered server-side challenge; never grants authority itself.
   if($approve&&$r->mode==='numeric'&&!hash_equals((string)$r->number_hash,hash('sha256',$r->nonce_hash.':'.($number??'')))) {
    $attempts=$r->attempts+1;DB::table('labor_binding_requests')->where('id',$id)->update(['attempts'=>$attempts,'status'=>$attempts>=$r->max_attempts?'rejected':'pending']);
    LaborControl::audit($org,$manager->id,'binding.number_failed',$id);return false;
   }
   DB::table('labor_binding_requests')->where('id',$id)->update(['status'=>$approve?'approved':'rejected','approved_by'=>$manager->id,'authority_id'=>$authority->id]);
   \App\Attendance\Security\Authorization::record($manager,$org,$authority,'binding.decision',$id);
   LaborControl::audit($org,$manager->id,$approve?'binding.approved':'binding.rejected',$id);return true;
  },3);
  abort_unless($result,422,'El número no coincide. Revisa el que muestra el navegador del titular; los intentos son limitados.');
 }
 public function consume(User $u,int $org,int $id,string $nonce):array {
  LaborControl::enabled($org,'binding_enabled');
  return DB::transaction(function()use($u,$org,$id,$nonce){
   [$u,$g,$l,$e]=LaborControl::own($u,$org,true);
   $r=LaborControl::row('labor_binding_requests',$org,$id);
   abort_unless($r->user_id===$u->id&&$r->link_id===$l->id&&hash_equals($r->nonce_hash,hash('sha256',$nonce)),403);
   abort_unless($r->status==='approved'&&strtotime($r->expires_at)>now()->timestamp,409,'La solicitud no puede consumirse. Si se perdió la respuesta, inicia otra solicitud; el secreto anterior no se recupera.');
   LaborControl::period($org,$e->id,$r->employment_id);
   if($r->mode!=='automatic'){
    $a=LaborControl::row('labor_authorities',$org,$r->authority_id);abort_unless(LaborControl::live($a,true),403,'La autorización del responsable ya no está vigente.');
    LaborControl::actor(User::findOrFail($r->approved_by),true);
   }
   $policy=self::policy($org,true);
   if($r->replace_credential_id) {
    $old=LaborControl::row('labor_browser_credentials',$org,$r->replace_credential_id);abort_unless($old->user_id===$u->id&&$old->link_id===$l->id,403);
    DB::table('labor_browser_credentials')->where('id',$old->id)->whereNull('revoked_at')->update(['revoked_at'=>now(),'revoked_by'=>$u->id]);
    LaborControl::audit($org,$u->id,'binding.replaced',$old->id);
   }
   $count=DB::table('labor_browser_credentials')->where('organization_id',$org)->where('employee_id',$e->id)->whereNull('revoked_at')->where('expires_at','>',now())->count();
   abort_if($count>=$policy->browser_limit,409,'Alcanzaste el límite de navegadores. Revoca o reemplaza uno desde Mi navegador.');
   $secret=self::secret();$expires=now()->addDays($policy->credential_days);
   $credential=DB::table('labor_browser_credentials')->insertGetId(['organization_id'=>$org,'employee_id'=>$e->id,'user_id'=>$u->id,'link_id'=>$l->id,'request_id'=>$id,'secret_hash'=>hash('sha256',$secret),'issued_at'=>now(),'expires_at'=>$expires]);
   DB::table('labor_binding_requests')->where('id',$id)->update(['status'=>'consumed','consumed_at'=>now()]);
   if(isset($a))\App\Attendance\Security\Authorization::record($u,$org,$a,'binding.consume',$credential);
   LaborControl::audit($org,$u->id,'binding.issued',$credential);
   return ['id'=>$credential,'secret'=>$secret,'minutes'=>$policy->credential_days*1440];
  },3);
 }
 public function authenticate(int $org,string $secret):array {
  LaborControl::enabled($org,'binding_enabled');
  abort_unless(preg_match('/\A[a-f0-9]{64}\z/',$secret),403,'Vincula este navegador para checar.');
  // Discover only; re-read after locking holder to serialize issuance/revocation without tenant-wide locks.
  $c=DB::table('labor_browser_credentials')->where('organization_id',$org)->where('secret_hash',hash('sha256',$secret))->first();
  abort_unless($c,403,'Vincula este navegador para checar.');
  [$u,$g,$l,$e]=LaborControl::own(User::findOrFail($c->user_id),$org,true);
  $c=LaborControl::row('labor_browser_credentials',$org,$c->id);
  abort_unless(!$c->revoked_at&&strtotime($c->expires_at)>now()->timestamp&&$c->link_id===$l->id,403,'La vinculación venció o fue revocada. Solicita una nueva; puedes reportar la incidencia al responsable.');
  return [$u,$g,$l,$e,$c];
 }
 public function revoke(User $actor,int $org,int $id):void {
  LaborControl::enabled($org,'binding_enabled');
  DB::transaction(function()use($actor,$org,$id){
   $c=LaborControl::row('labor_browser_credentials',$org,$id,false);
   LaborControl::actor(User::findOrFail($c->user_id),true);
   LaborControl::actor($actor);
   if($c->user_id!==$actor->id){
    $request=LaborControl::row('labor_binding_requests',$org,$c->request_id,false);
    $period=LaborControl::row('employments',$org,$request->employment_id,false);
    LaborControl::require($actor,$org,'binding.manage',$period->employer_entity_id,$request->center_id,$c->employee_id,$period->id);
   }
   else LaborControl::own($actor,$org,false);
   $c=LaborControl::row('labor_browser_credentials',$org,$id);
   if(!$c->revoked_at){DB::table('labor_browser_credentials')->where('id',$id)->update(['revoked_at'=>now(),'revoked_by'=>$actor->id]);LaborControl::audit($org,$actor->id,'binding.revoked',$id);}
  },3);
 }
}
