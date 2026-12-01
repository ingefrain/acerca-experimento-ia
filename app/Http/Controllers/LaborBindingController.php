<?php
namespace App\Http\Controllers;
use App\Attendance\{LaborBinding,LaborControl};
use App\Models\Organization;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
final class LaborBindingController extends Controller {
 public static function cookie(int $org):string{return 'labor_credential_'.$org;}
 private function base(int $org):array {LaborControl::enabled($org,'binding_enabled');return ['org'=>$org,'organization'=>Organization::withoutGlobalScope('tenant')->findOrFail($org)];}
 public function show(Request $r,int $org) {
  $data=$this->base($org);[$u,$g,$l,$e]=LaborControl::own($r->user(),$org,false,false);
  $periods=DB::table('employments')->where('organization_id',$org)->where('employee_id',$e->id)->where('status','confirmed')->get();
  foreach($periods as $period)$period->employer_name=DB::table('employer_identity_versions')->where('organization_id',$org)->where('id',$period->hire_identity_version_id)->value('legal_name');
  $credentials=DB::table('labor_browser_credentials')->where('organization_id',$org)->where('user_id',$u->id)->orderByDesc('id')->get();
  $policy=LaborBinding::policy($org);$pending=null;$number=null;
  if($id=$r->session()->get('labor_request_'.$org))$pending=DB::table('labor_binding_requests')->where('organization_id',$org)->where('id',$id)->where('user_id',$u->id)->first();
  $centers=config('attendance.centers_enabled')?DB::table('labor_centers')->where('organization_id',$org)->whereIn('employer_entity_id',$periods->pluck('employer_entity_id'))->where('status','active')->get():collect();
  return view('labor.flow.binding',$data+compact('periods','credentials','policy','pending','number','centers'));
 }
 public function request(Request $r,int $org) {
  $result=app(LaborBinding::class)->request($r->user(),$org,$r->only('employment_id','center_id','browser_label','confirm','replace_credential_id'));
  $r->session()->put('labor_request_'.$org,$result['request_id']);
  $r->session()->put('labor_number_'.$org,$result['number']); // Short-lived display; not an authentication secret.
  return redirect()->route('labor.flow.binding',$org)->cookie(cookie('labor_nonce_'.$org,$result['nonce'],$result['request_minutes'],'/laboral/'.$org,null,true,true,false,'strict'));
 }
 public function consume(Request $r,int $org) {
  $d=$r->validate(['request_id'=>'required|integer']);
  $c=app(LaborBinding::class)->consume($r->user(),$org,(int)$d['request_id'],(string)$r->cookie('labor_nonce_'.$org));
  $r->session()->forget(['labor_request_'.$org,'labor_number_'.$org]);
  return redirect()->route('labor.flow.binding',$org)->with('status','Navegador vinculado para checar. Cerrar sesión no revoca esta vinculación.')
   ->cookie(cookie(self::cookie($org),$c['secret'],$c['minutes'],'/laboral/'.$org,null,true,true,false,'strict'))
   ->withoutCookie('labor_nonce_'.$org,'/laboral/'.$org);
 }
 public function revoke(Request $r,int $org,int $credential) {
  app(LaborBinding::class)->revoke($r->user(),$org,$credential);return back()->with('status','Vinculación revocada. Tu cuenta y tus otros accesos se conservan.');
 }
 public function queue(Request $r,int $org) {
  $data=$this->base($org);LaborControl::actor($r->user());
  $authorities=DB::table('labor_authorities')->where('organization_id',$org)->where('user_id',$r->user()->id)->where('capability','binding.manage')->get();
  abort_unless($authorities->contains(fn($a)=>LaborControl::live($a)),403);
  $requests=DB::table('labor_binding_requests as b')->join('employees as e',fn($j)=>$j->on('e.organization_id','=','b.organization_id')->on('e.id','=','b.employee_id'))->join('employee_access_identifiers as i',fn($j)=>$j->on('i.organization_id','=','e.organization_id')->on('i.id','=','e.identifier_id'))->join('employments as p',fn($j)=>$j->on('p.organization_id','=','b.organization_id')->on('p.id','=','b.employment_id'))->where('b.organization_id',$org)->where('b.status','pending')->where('b.expires_at','>',now())->select('b.*','e.display_name','i.employee_number','p.employer_entity_id')->orderBy('b.id')->get()->filter(fn($b)=>LaborControl::authority($r->user(),$org,'binding.manage',$b->employer_entity_id,$b->center_id,$b->employee_id,employment:$b->employment_id));
  $policy=LaborBinding::policy($org);$canConfigure=(bool)LaborControl::authority($r->user(),$org,'binding.configure');
  return view('labor.flow.binding-queue',$data+compact('requests','policy','canConfigure'));
 }
 public function decide(Request $r,int $org,int $binding) {
  $d=$r->validate(['decision'=>'required|in:approve,reject','number'=>'nullable|digits:4']);
  app(LaborBinding::class)->decide($r->user(),$org,$binding,$d['decision']==='approve',$d['number']??null);
  if($r->expectsJson())return response()->json(['confirmed'=>true,'redirect'=>route('labor.flow.binding.queue',$org),'message'=>$d['decision']==='approve'?'Solicitud autorizada. El titular debe finalizar en su navegador.':'Solicitud rechazada.']);
  return back()->with('status',$d['decision']==='approve'?'Solicitud autorizada. El titular debe finalizar en su navegador.':'Solicitud rechazada.');
 }
 public function configure(Request $r,int $org) {
  app(LaborBinding::class)->configure($r->user(),$org,$r->only('mode','request_minutes','attempts','browser_limit','credential_days','revision'));return back()->with('status','Configuración guardada para nuevas solicitudes.');
 }
}
