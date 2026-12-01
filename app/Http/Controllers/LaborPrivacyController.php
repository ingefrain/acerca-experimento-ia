<?php
namespace App\Http\Controllers;
use App\Attendance\{LaborControl,LaborPrivacy,LaborAuthorities};
use App\Models\Organization;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
final class LaborPrivacyController extends Controller {
 private function base(int $org):array {LaborControl::enabled($org);return ['org'=>$org,'organization'=>Organization::withoutGlobalScope('tenant')->findOrFail($org)];}
 public function directory(Request $r,int $org) {
  $data=$this->base($org);LaborControl::actor($r->user());
  $employers=DB::table('employer_entities')->where('organization_id',$org)->get()->filter(fn($e)=>LaborControl::authority($r->user(),$org,'privacy.manage',$e->id));
  abort_unless($employers->isNotEmpty()||LaborControl::authority($r->user(),$org,'privacy.manage'),403);
  foreach($employers as $e){$e->label=DB::table('employer_identity_versions')->where('organization_id',$org)->where('employer_entity_id',$e->id)->orderByDesc('version')->value('legal_name');$e->notice=DB::table('labor_privacy_versions')->where('organization_id',$org)->where('employer_entity_id',$e->id)->where('effective_at','<=',now())->orderByDesc('effective_at')->first();}
  return view('labor.flow.privacy-directory',$data+compact('employers'));
 }
 public function index(Request $r,int $org) {
  $data=$this->base($org);[$u,$g,$l,$e]=LaborControl::own($r->user(),$org,false,false);
  $employers=DB::table('employments')->where('organization_id',$org)->where('employee_id',$e->id)->where('status','confirmed')->pluck('employer_entity_id');
  $notices=DB::table('labor_privacy_versions')->where('organization_id',$org)->whereIn('employer_entity_id',$employers)->orderByDesc('published_at')->paginate(10);
  $received=DB::table('labor_privacy_receipts')->where('organization_id',$org)->where('user_id',$u->id)->where('link_id',$l->id)->pluck('notice_id')->all();
  return view('labor.flow.notices',$data+compact('notices','received'));
 }
 public function show(Request $r,int $org,int $notice) {
  $data=$this->base($org);[$v,$l,$e]=app(LaborPrivacy::class)->visible($r->user(),$org,$notice);
  $receipt=DB::table('labor_privacy_receipts')->where('organization_id',$org)->where('notice_id',$notice)->where('link_id',$l->id)->where('user_id',$r->user()->id)->first();
  return view('labor.flow.notice',$data+compact('v','receipt'));
 }
 public function receive(Request $r,int $org,int $notice) {
  $d=$r->validate(['content_hash'=>'required|string|size:64','confirm'=>'accepted','user_id'=>'prohibited','link_id'=>'prohibited']);
  app(LaborPrivacy::class)->receive($r->user(),$org,$notice,$d['content_hash']);
  return back()->with('status','Recepción registrada. No implica conformidad con jornadas ni modifica tus derechos.');
 }
 public function manage(Request $r,int $org,int $employer) {
  $data=$this->base($org);abort_unless(LaborControl::authority($r->user(),$org,'privacy.manage',$employer),403);
  LaborControl::row('employer_entities',$org,$employer,false);
  $versions=DB::table('labor_privacy_versions')->where('organization_id',$org)->where('employer_entity_id',$employer)->orderByDesc('version')->paginate(10);
  $current=DB::table('labor_privacy_versions')->where('organization_id',$org)->where('employer_entity_id',$employer)->where('effective_at','<=',now())->orderByDesc('effective_at')->orderByDesc('version')->first();
  $draft=DB::table('labor_privacy_drafts')->where('organization_id',$org)->where('employer_entity_id',$employer)->first();
  $employerName=DB::table('employer_identity_versions')->where('organization_id',$org)->where('employer_entity_id',$employer)->orderByDesc('version')->value('legal_name');
  $source=null;if($r->query('clone')) {$source=LaborControl::row('labor_privacy_versions',$org,(int)$r->query('clone'),false);abort_unless($source->employer_entity_id===$employer,404);}
  $links=DB::table('employee_account_links as l')->join('employments as p',fn($j)=>$j->on('p.organization_id','=','l.organization_id')->on('p.employee_id','=','l.employee_id'))->where('l.organization_id',$org)->where('l.status','accepted')->where('p.employer_entity_id',$employer)->where('p.status','confirmed')->distinct()->pluck('l.id');
  $received=$current?DB::table('labor_privacy_receipts')->where('organization_id',$org)->where('notice_id',$current->id)->whereIn('link_id',$links)->count():0;
  $pendingCount=$links->count()-$received;
  return view('labor.flow.privacy-manage',$data+compact('versions','current','draft','source','employer','employerName','received','pendingCount'));
 }
 public function save(Request $r,int $org,int $employer) {
  app(LaborPrivacy::class)->save($r->user(),$org,$employer,$r->only('revision','title','text','effective_at'));
  return redirect()->route('labor.flow.privacy.manage',compact('org','employer'))->with('status','Borrador guardado. Aún no se ha publicado.');
 }
 public function publish(Request $r,int $org,int $employer) {
  $d=$r->validate(['revision'=>'required|integer|min:1','confirm'=>'accepted']);
  app(LaborPrivacy::class)->publish($r->user(),$org,$employer,(int)$d['revision']);
  return back()->with('status','Versión publicada e inmutable. Su vigencia depende de la fecha indicada.');
 }
 public function onboarding(Request $r,int $org) {
  $data=$this->base($org);
  abort_unless(DB::table('labor_onboarding_operators')->where('organization_id',$org)->where('user_id',$r->user()->id)->whereNull('revoked_at')->where('expires_at','>',now())->exists(),403);
  $accounts=\App\Attendance\AuthorityProfiles::eligible($org,$r->user()->id)->orderBy('name')->get(['id','name','username']);
  $authorities=DB::table('labor_authorities as a')->join('users as u','u.id','=','a.user_id')->where('a.organization_id',$org)->orderByDesc('a.id')->select('a.*','u.name as account_name','u.username')->paginate(15);
  $employers=DB::table('employer_entities')->where('organization_id',$org)->get();
  foreach($employers as $e)$e->label=DB::table('employer_identity_versions')->where('organization_id',$org)->where('employer_entity_id',$e->id)->orderByDesc('version')->value('legal_name');
  $centers=DB::table('labor_centers')->where('organization_id',$org)->get();
  return view('labor.flow.authority',$data+compact('accounts','authorities','employers','centers')+['capabilities'=>LaborControl::CAPS,'profiles'=>\App\Attendance\AuthorityProfiles::all(),'labels'=>\App\Attendance\AuthorityProfiles::labels()]);
 }
 public function grant(Request $r,int $org) {
  if($r->has('profile'))abort(422,'Actualiza la pantalla y revisa el efecto antes de confirmar un perfil. No se concedió ninguna facultad.');
  if($r->has('expiry_mode'))$r->merge(['expires_at'=>\App\Attendance\AuthorityExpiry::resolve($org,$r->all())]);
  app(LaborAuthorities::class)->grant($r->user(),$org,$r->only('user_id','capability','employer_entity_id','center_id','employee_id','parent_id','expires_at','verified_reference'));
  return back()->with('status','Facultad concedida al alcance indicado. Se conserva evidencia de la comprobación.');
 }
 public function revoke(Request $r,int $org,int $authority) {
  app(LaborAuthorities::class)->revoke($r->user(),$org,$authority);return back()->with('status','Facultad revocada; sus delegaciones dejan de autorizar operaciones.');
 }
 public function assisted(Request $r,int $org,int $employer) {
  $d=$r->validate(['employee_id'=>'required|integer','notice_id'=>'required|integer','reference'=>'required|string|min:8|max:160']);
  $v=LaborControl::row('labor_privacy_versions',$org,(int)$d['notice_id'],false);abort_unless((int)$v->employer_entity_id===$employer,404);
  app(LaborPrivacy::class)->assisted($r->user(),$org,(int)$d['employee_id'],(int)$d['notice_id'],$d['reference']);
  return back()->with('status','Entrega asistida registrada por separado. No es un recibo personal del empleado.');
 }
 public function authorities(Request $r,int $org) {
  $data=$this->base($org);LaborControl::actor($r->user());
  $authorities=DB::table('labor_authorities')->where('organization_id',$org)->where('user_id',$r->user()->id)->orderBy('id')->get();
  abort_unless($authorities->isNotEmpty(),403);
  $children=DB::table('labor_authorities')->where('organization_id',$org)->where('granted_by',$r->user()->id)->orderByDesc('id')->get();
  return view('labor.flow.authorities',$data+compact('authorities','children'));
 }
 public function delegate(Request $r,int $org) {
  if($r->has('expiry_mode'))$r->merge(['expires_at'=>\App\Attendance\AuthorityExpiry::resolve($org,$r->all())]);
  $d=$r->validate(['parent_id'=>'required|integer','username'=>'required|string|max:160','expires_at'=>'required|date|after:now','employer_entity_id'=>'nullable|integer','center_id'=>'nullable|integer','employee_id'=>'nullable|integer']);
  $parent=LaborControl::row('labor_authorities',$org,(int)$d['parent_id'],false);abort_unless((int)$parent->user_id===$r->user()->id,403);
  $beneficiary=\App\Models\User::where('username',$d['username'])->first();
  abort_unless($beneficiary,422,'No se encontró una cuenta personal compatible. Confirma su nombre de usuario con el titular.');
  $input=['parent_id'=>$parent->id,'user_id'=>$beneficiary->id,'capability'=>$parent->capability,'expires_at'=>$d['expires_at'],'verified_reference'=>'Delegación explícita desde sesión del responsable'];
  foreach(['employer_entity_id','center_id','employee_id'] as $k)$input[$k]=$d[$k]??$parent->$k;
  app(LaborAuthorities::class)->grant($r->user(),$org,$input);
  return back()->with('status','Delegación registrada dentro del alcance y vigencia indicados.');
 }
 public function hub(Request $r) {
  $destinations=LaborControl::navigation($r->user());abort_unless($destinations,403);
  return view('labor.flow.hub',compact('destinations'));
 }
}
