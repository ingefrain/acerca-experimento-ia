<?php
namespace App\Http\Controllers;
use App\Attendance\{LaborNavigation,LaborControl,LocalAcceptance,EmployeeAccessFeature};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
final class LaborNavigationController extends Controller {
 public function index(Request $r){$destinations=LaborNavigation::destinations($r->user());$onboarding=LaborNavigation::onboarding($r->user());abort_unless($destinations||$onboarding,403);$selected=(int)$r->session()->get('organization_id');$org=(int)($r->query('org')??(collect($destinations)->contains('org',$selected)?$selected:($destinations[0]['org']??0)));if($org)abort_unless(collect($destinations)->contains('org',$org)||($onboarding&&DB::table('labor_onboarding_operators')->where('organization_id',$org)->where('user_id',$r->user()->id)->whereNull('revoked_at')->where('expires_at','>',now())->exists()),403);$groups=$org?LaborNavigation::groups($r->user(),$org):[];$operators=$onboarding?DB::table('labor_onboarding_operators as p')->join('organizations as o','o.id','=','p.organization_id')->where('p.user_id',$r->user()->id)->whereIn('o.id',EmployeeAccessFeature::organizations())->whereNull('p.revoked_at')->where('p.expires_at','>',now())->get(['o.id','o.name']):collect();$setup=($org&&$groups)?app(\App\Attendance\LaborSetup::class)->summary($r->user(),$org):null;return view('labor.navigation',compact('destinations','onboarding','org','groups','operators','setup'));}
 public function open(Request $r,int $org,string $section){
  abort_unless(collect(LaborNavigation::destinations($r->user()))->contains('org',$org),403);
  abort_unless($r->user()->organizations()->withoutGlobalScope('tenant')->whereKey($org)->wherePivot('is_active',true)->exists(),403);
  $route=['employees'=>'admin.labor.employees','employers'=>'admin.labor.employers','access'=>'admin.employee-access.index'][$section]??null;abort_unless($route,404);
  $r->session()->put('organization_id',$org);return redirect()->route($route);
 }
 public function select(Request $r){$id=(int)$r->validate(['organization'=>'required|integer'])['organization'];abort_unless(collect(LaborNavigation::destinations($r->user()))->contains('org',$id),403);abort_unless($r->user()->organizations()->withoutGlobalScope('tenant')->whereKey($id)->wherePivot('is_active',true)->exists(),403);$r->session()->put('organization_id',$id);return redirect()->route('labor.navigation',['org'=>$id]);}
}
