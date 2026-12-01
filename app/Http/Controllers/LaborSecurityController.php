<?php
namespace App\Http\Controllers;
use App\Attendance\{AuthorityProfiles,LaborControl};
use App\Attendance\Security\{Authorization,ProfileAccess};
use App\Models\{User,Organization};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
final class LaborSecurityController extends Controller {
 public function index(Request $r,int $org,string $section='users',?int $user=null,?int $group=null) {
  ProfileAccess::manage($r->user(),$org);$r->validate(['q'=>'nullable|string|max:120']);
  $organization=Organization::withoutGlobalScope('tenant')->findOrFail($org);$root=ProfileAccess::root($r->user(),$org)!==null;
  $canAssign=$root||LaborControl::authority($r->user(),$org,'authority.memberships.manage');$canEdit=$root||LaborControl::authority($r->user(),$org,'authority.profiles.manage');
  $onboarding=$root&&!DB::table('labor_access_changes')->where('organization_id',$org)->where('action','designate')->whereNotNull('committed_at')->exists();
  $accounts=User::whereIn('id',DB::table('organization_user')->where('organization_id',$org)->select('user_id'))->orderBy('name')->get(['id','name','username','is_active','activation_pending','internal_role','is_super_admin']);
  $profiles=DB::table('labor_security_profiles')->where('organization_id',$org)->orderBy('name')->get();$caps=DB::table('labor_security_profile_capabilities')->where('organization_id',$org)->get()->groupBy('version_id');
  foreach($profiles as $p)$p->caps=$caps->get($p->current_version_id,collect())->pluck('capability')->all();
  $groups=DB::table('labor_security_groups')->where('organization_id',$org)->orderBy('name')->get();
  $assignments=DB::table('labor_profile_assignments as a')->join('labor_security_profiles as p',fn($q)=>$q->on('p.id','=','a.profile_id')->on('p.organization_id','=','a.organization_id'))->where('a.organization_id',$org)->select('a.*','p.name as profile_name')->orderBy('a.id')->get();
  $memberships=DB::table('labor_security_memberships')->where('organization_id',$org)->orderBy('id')->get();
  $query=User::whereIn('id',$accounts->pluck('id'));if($r->filled('q'))$query->where(fn($q)=>$q->where('name','like','%'.$r->query('q').'%')->orWhere('username','like','%'.$r->query('q').'%'));$users=$query->orderBy('name')->orderBy('id')->paginate(10)->withQueryString();
  if($users->currentPage()>$users->lastPage()&&$section==='users'&&!$user)return redirect()->route('labor.security.users',['org'=>$org,'q'=>$r->query('q'),'page'=>$users->lastPage()]);
  $person=$user?$accounts->firstWhere('id',$user):null;if($user)abort_unless($person,404);$team=$group?$groups->firstWhere('id',$group):null;if($group)abort_unless($team,404);
  $exceptions=$person?DB::table('labor_authorities')->where('organization_id',$org)->where('user_id',$person->id)->where('origin_kind','individual_legacy')->orderBy('id')->get():collect();
  $versions=DB::table('labor_security_profile_versions')->where('organization_id',$org)->orderByDesc('id')->get();
  $employers=DB::table('employer_entities')->where('organization_id',$org)->get();$identities=DB::table('employer_identity_versions')->where('organization_id',$org)->orderByDesc('version')->get()->unique('employer_entity_id')->keyBy('employer_entity_id');foreach($employers as $e)$e->label=$identities->get($e->id)?->legal_name??'Entidad patronal';
  $centers=DB::table('labor_centers')->where('organization_id',$org)->get();
  // Employment names are exposed only when the manager independently has employee.view.
  $periods=DB::table('employments')->where('organization_id',$org)->get()->filter(fn($p)=>LaborControl::authority($r->user(),$org,'employee.view',$p->employer_entity_id,null,$p->employee_id,employment:$p->id));
  $employees=DB::table('employees')->where('organization_id',$org)->get()->filter(fn($e)=>$periods->contains('employee_id',$e->id)||LaborControl::authority($r->user(),$org,'employee.view',employee:$e->id));
  return view('labor.security.index',compact('org','organization','section','root','onboarding','canAssign','canEdit','accounts','profiles','groups','assignments','memberships','users','person','team','exceptions','versions','employers','centers','employees','periods')+['catalog'=>ProfileAccess::catalog(),'labels'=>AuthorityProfiles::labels()]);
 }
 public function user(Request $r,int $org,int $user){return $this->index($r,$org,'users',$user);}
 public function group(Request $r,int $org,int $group){return $this->index($r,$org,'groups',null,$group);}
 public function preview(Request $r,int $org){$v=app(ProfileAccess::class)->preview($r->user(),$org,$r->except('_token'));$p=$v['plan'];$names=User::whereIn('id',$p['users'])->pluck('name')->all();return response()->json(['review_token'=>$v['token'],'summary'=>['people'=>$names,'add'=>count($p['add']),'remove'=>count($p['remove']),'dependent'=>count($p['dependent_authorities']),'retained'=>$p['retained_sources'],'existing'=>count($p['existing']),'action'=>$r->input('action'),'profiles'=>array_values(array_unique(array_merge(array_column($p['profiles'],'name'),DB::table('labor_profile_assignments as a')->join('labor_security_profiles as p','p.id','=','a.profile_id')->where('a.organization_id',$org)->whereIn('a.id',$p['withdraw'])->pluck('p.name')->all()))),'scope'=>match($r->input('scope_kind')){'organization'=>'Toda la empresa','employer'=>'Entidad patronal seleccionada','center'=>'Obra seleccionada','employee'=>'Expediente seleccionado','employment'=>'Relación laboral seleccionada',default=>null},'validity'=>isset($p['new_assignments'][0])?($p['new_assignments'][0]['expires']===null?'Hasta que se retire':$p['new_assignments'][0]['expires'].' UTC'):null]]);}
 public function confirm(Request $r,int $org){$d=$r->validate(['review_token'=>'required|string','confirm'=>'accepted']);return response()->json(app(ProfileAccess::class)->execute($r->user(),$org,$d['review_token']));}
}
