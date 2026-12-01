<?php
namespace App\Http\Controllers;
use App\Attendance\{AuthorityAccess,AuthorityProfiles,LaborAuthorities,LaborControl};
use App\Models\{User,Organization};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
final class LaborAccessController extends Controller {
 private function base(Request $r,int $org):array {AuthorityAccess::operator($r->user(),$org);return ['org'=>$org,'organization'=>Organization::withoutGlobalScope('tenant')->findOrFail($org)];}
 private function form(Request $r,int $org):array {
  $accounts=AuthorityProfiles::eligible($org,$r->user()->id)->orderBy('name')->get(['id','name','username']);
  $employers=DB::table('employer_entities')->where('organization_id',$org)->get();foreach($employers as $e)$e->label=DB::table('employer_identity_versions')->where('organization_id',$org)->where('employer_entity_id',$e->id)->orderByDesc('version')->value('legal_name');
  $centers=DB::table('labor_centers')->where('organization_id',$org)->get();return compact('accounts','employers','centers')+['profiles'=>AuthorityProfiles::all(),'labels'=>AuthorityProfiles::labels()];
 }
 public function index(Request $r,int $org){
  if(config('attendance.security_management_enabled')){\App\Attendance\Security\ProfileAccess::manage($r->user(),$org);return redirect()->route('labor.security.users',$org);}
  if(config('attendance.security_management_enabled')){\App\Attendance\Security\ProfileAccess::manage($r->user(),$org);return redirect()->route('labor.security.users',$org);}
  $data=$this->base($r,$org);$d=$r->validate(['q'=>'nullable|string|max:120']);$q=User::whereIn('id',DB::table('labor_authorities')->where('organization_id',$org)->select('user_id'));
  if(!empty($d['q']))$q->where(fn($q)=>$q->where('name','like','%'.$d['q'].'%')->orWhere('username','like','%'.$d['q'].'%'));
  $users=$q->orderBy('name')->orderBy('id')->paginate(10)->withQueryString();
  if($users->currentPage()>$users->lastPage())return redirect()->route('labor.flow.onboarding',['org'=>$org,'q'=>$d['q']??null,'page'=>$users->lastPage()]);
  $rows=DB::table('labor_authorities')->where('organization_id',$org)->whereIn('user_id',$users->pluck('id'))->orderBy('id')->get()->groupBy('user_id');
  foreach($users as $u){$u->access_groups=AuthorityAccess::groups($org,$u,$rows->get($u->id,collect()));$live=$u->access_groups->flatMap(fn($g)=>$g['live']);$u->access_status=(!$u->is_active||$u->activation_pending)?'Cuenta no habilitada':($live->isEmpty()?'Sin acceso laboral vigente':'Acceso laboral vigente');$u->access_count=$live->pluck('capability')->unique()->count();$ends=$live->map(fn($a)=>AuthorityAccess::until($a));$u->expiry_first=$ends->min();$u->expiry_last=$ends->max();}
  return view('labor.flow.access-users',$data+$this->form($r,$org)+compact('users'));
 }
 public function show(Request $r,int $org,int $user){
  $data=$this->base($r,$org);$rows=DB::table('labor_authorities')->where('organization_id',$org)->where('user_id',$user)->orderBy('capability')->orderByDesc('id')->get();
  abort_unless($rows->isNotEmpty()||AuthorityProfiles::eligible($org,$r->user()->id)->whereKey($user)->exists(),404);
  $person=User::findOrFail($user);$groups=AuthorityAccess::groups($org,$person,$rows);return view('labor.flow.access-user',$data+$this->form($r,$org)+compact('person','groups'));
 }
 public function preview(Request $r,int $org){
  $data=$this->base($r,$org);$review=app(AuthorityAccess::class)->preview($r->user(),$org,$r->except('_token'));$person=User::findOrFail($review['plan']['user_id']);return view('labor.flow.access-review',$data+$review+compact('person'));
 }
 public function confirm(Request $r,int $org){
  $this->base($r,$org);$d=$r->validate(['review_token'=>'required|string','confirm'=>'accepted','user_id'=>'required|integer']);
  // Destination is derived from the sealed token; a posted ID cannot redirect into another user's access.
  try{$sealed=json_decode(\Illuminate\Support\Facades\Crypt::decryptString($d['review_token']),true,flags:JSON_THROW_ON_ERROR);}catch(\Throwable $e){abort(422,'Revisión inválida.');}
  abort_unless((int)($sealed['input']['user_id']??0)===(int)$d['user_id'],403);
  $ids=app(AuthorityAccess::class)->confirm($r->user(),$org,$d['review_token']);$url=route('labor.flow.access.user',[$org,$d['user_id']]);$message=count($ids)?count($ids).' facultades nuevas concedidas. Las concesiones anteriores se conservan.':'Sin cambios: las facultades ya estaban cubiertas; no se duplicaron ni extendieron vigencias.';
  return $r->expectsJson()?response()->json(['confirmed'=>true,'message'=>$message,'redirect'=>$url]):redirect($url)->with('status',$message);
 }
 public function revoke(Request $r,int $org,int $user,int $authority){
  $this->base($r,$org);$r->validate(['confirm'=>'accepted']);$a=LaborControl::row('labor_authorities',$org,$authority,false);abort_unless((int)$a->user_id===$user,404);
  app(LaborAuthorities::class)->revoke($r->user(),$org,$authority);$url=route('labor.flow.access.user',[$org,$user]);$message='Concesión revocada. Sus delegaciones dejan de autorizar; los demás accesos se conservan.';
  return $r->expectsJson()?response()->json(['confirmed'=>true,'message'=>$message,'redirect'=>$url]):redirect($url)->with('status',$message);
 }
}
