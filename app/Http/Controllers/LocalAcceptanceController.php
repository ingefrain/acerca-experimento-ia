<?php
namespace App\Http\Controllers;
use App\Attendance\{LocalAcceptance,LaborControl,LaborAuthorities};
use App\Models\{Organization,User};
use App\Identity\IdentitySupport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB,Hash};
final class LocalAcceptanceController extends Controller {
 public function index(Request $r){
  LocalAcceptance::requireOperator($r->user());$filter=$r->validate(['q'=>'nullable|string|max:120','state'=>'nullable|in:enabled,pending']);$enabled=LocalAcceptance::organizations();
  $q=Organization::withoutGlobalScope('tenant')->whereIn('id',DB::table('labor_control_events')->where('action','acceptance.created')->select('organization_id'));
  if(!empty($filter['q']))$q->where('name','like','%'.$filter['q'].'%');
  if(($filter['state']??'')==='enabled')$q->whereIn('id',$enabled);elseif(($filter['state']??'')==='pending')$q->whereNotIn('id',$enabled);
  $organizations=$q->orderByDesc('id')->paginate(10)->withQueryString();return view('labor.acceptance.start',compact('organizations','enabled'));
 }
 public function show(Request $r,int $org){
  LocalAcceptance::requireOperator($r->user());$organization=LocalAcceptance::owned($org);$enabled=in_array($org,LocalAcceptance::organizations(),true);
  $responsibles=User::whereIn('id',DB::table('labor_control_events')->where('organization_id',$org)->where('action','acceptance.responsible')->select('subject_id'))->get(['id','name','username','is_active']);
  foreach($responsibles as $u)$u->live_authorities=DB::table('labor_authorities')->where('organization_id',$org)->where('user_id',$u->id)->get()->filter(fn($a)=>LaborControl::live($a))->count();
  return view('labor.acceptance.show',compact('org','organization','enabled','responsibles'));
 }
 private function result(Request $r,string $message,?string $redirect=null){return $r->expectsJson()?response()->json(['confirmed'=>true,'message'=>$message,'redirect'=>$redirect??$r->url()]):back()->with('status',$message);}
 public function codeAvailability(Request $r){
  LocalAcceptance::requireOperator($r->user());
  $key='acceptance-company-code:'.$r->user()->id;
  abort_if(\Illuminate\Support\Facades\RateLimiter::tooManyAttempts($key,30),429,'Espera un minuto antes de comprobar otro código.');
  \Illuminate\Support\Facades\RateLimiter::hit($key,60);
  $code=\App\Identity\CompanyCode::normalized($r->query('code'),'code',8);
  return response()->json(['available'=>!Organization::withoutGlobalScope('tenant')->where('employee_login_code',$code)->exists()])->header('Cache-Control','private, no-store');
 }
 public function create(Request $r){
  LocalAcceptance::requireOperator($r->user());
  $r->merge(['code'=>\App\Identity\CompanyCode::normalized($r->input('code'),'code',8)]);
  $d=$r->validate(['name'=>['required','string','max:120','regex:/fictici[oa]/iu'],'code'=>'required|string','command_id'=>'required|uuid','confirm'=>'accepted','enable_evaluation'=>'sometimes|accepted']);
  try { $createdId=DB::transaction(function()use($r,$d){
   LocalAcceptance::requireOperator($r->user());$slug='evaluacion-'.$d['command_id'];
   $existing=Organization::withoutGlobalScope('tenant')->where('slug',$slug)->first();if($existing){LocalAcceptance::owned($existing->id);if(!empty($d['enable_evaluation']))LocalAcceptance::enableEvaluation($r->user(),$existing->id);return $existing->id;}
   if(Organization::withoutGlobalScope('tenant')->where('employee_login_code',$d['code'])->exists())throw \Illuminate\Validation\ValidationException::withMessages(['code'=>'El código no está disponible. Elige otro.']);
   $o=new Organization;$o->forceFill(['name'=>$d['name'],'slug'=>$slug,'employee_login_code'=>$d['code'],'is_active'=>true,'created_by'=>$r->user()->id,'notes'=>'Evaluación ficticia local; sin contratación comercial'])->save();LaborControl::audit($o->id,$r->user()->id,'acceptance.created',$o->id);if(!empty($d['enable_evaluation']))LocalAcceptance::enableEvaluation($r->user(),$o->id);return $o->id;
  },3); } catch (\Illuminate\Database\UniqueConstraintViolationException $e) {
   // The unique index is authoritative if another request wins after availability/preflight.
   $existing=Organization::withoutGlobalScope('tenant')->where('slug','evaluacion-'.$d['command_id'])->first();
   if(!$existing)throw \Illuminate\Validation\ValidationException::withMessages(['code'=>'El código dejó de estar disponible. Elige otro.']);
   LocalAcceptance::owned($existing->id);$createdId=$existing->id;if(!empty($d['enable_evaluation']))LocalAcceptance::enableEvaluation($r->user(),$createdId);
  }
  return $this->result($r,(!empty($d['enable_evaluation'])?'Empresa ficticia creada y evaluación habilitada. Designa su responsable.':'Organización ficticia creada. Todavía no tiene habilitación ni responsables.'),route('labor.acceptance.show',$createdId));
 }
 public function enable(Request $r,int $org){LocalAcceptance::requireOperator($r->user());$r->validate(['confirm'=>'accepted']);LocalAcceptance::enableEvaluation($r->user(),$org);return $this->result($r,'Evaluación habilitada sólo para esta organización.',route('labor.acceptance.show',$org));}
 public function responsible(Request $r,int $org){LocalAcceptance::requireOperator($r->user());LocalAcceptance::owned($org);abort_unless(in_array($org,LocalAcceptance::organizations(),true),409);$d=$r->validate(['name'=>'required|string|max:120','username'=>'required|string|max:32','password'=>\App\Security\AccountPasswordRules::rules(),'confirm'=>'accepted']);if(config('attendance.security_management_enabled'))$r->validate(['confirm_access_management'=>'accepted']);$username=IdentitySupport::username($d['username']);DB::transaction(function()use($r,$org,$d,$username){LocalAcceptance::requireOperator($r->user());abort_if(User::where('username',$username)->exists(),422,'El nombre de usuario ya existe; utiliza la delegación de facultades para una cuenta existente.');$u=new User;$u->forceFill(['name'=>$d['name'],'email'=>null,'username'=>$username,'password'=>Hash::make($d['password']),'is_active'=>true,'is_super_admin'=>false,'activation_pending'=>false,'welcome_seen_at'=>now(),'credential_version'=>1])->save();DB::table('organization_user')->insert(['organization_id'=>$org,'user_id'=>$u->id,'role'=>'organization_viewer','is_active'=>true,'created_at'=>now(),'updated_at'=>now()]);if(config('attendance.security_management_enabled')){$service=app(\App\Attendance\Security\ProfileAccess::class);$review=$service->preview($r->user(),$org,['action'=>'designate','command_uuid'=>(string)\Illuminate\Support\Str::uuid(),'user_ids'=>[$u->id],'scope_kind'=>'organization','expiry_mode'=>'indefinite','confirm_administration'=>true,'reason'=>'Designación inicial explícita de responsable de empresa ficticia']);$service->execute($r->user(),$org,$review['token']);}else{foreach(\App\Attendance\AuthorityProfiles::all()['responsible']['caps'] as $cap)app(LaborAuthorities::class)->grant($r->user(),$org,['user_id'=>$u->id,'capability'=>$cap,'expires_at'=>now()->addDays(30)->toIso8601String(),'verified_reference'=>'Responsable ficticio: facultades explícitas de evaluación local']);}LaborControl::audit($org,$r->user()->id,'acceptance.responsible',$u->id);});return $this->result($r,config('attendance.security_management_enabled')?'Responsable designado con administración de accesos hasta su retirada. Ingresa con esa cuenta para continuar.':'Responsable creado y autorizado expresamente durante 30 días. Cierra sesión e ingresa con esa cuenta para continuar.',route('labor.acceptance.show',$org));}
}
