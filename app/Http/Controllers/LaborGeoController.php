<?php
namespace App\Http\Controllers;
use App\Attendance\{LaborControl,LaborGeolocation};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
final class LaborGeoController extends Controller {
 public function index(Request $r,int $org){
  LaborControl::enabled($org,'geolocation_enabled');
  $canPolicy=(bool)LaborControl::authority($r->user(),$org,'geo.policy');
  $centers=DB::table('labor_centers')->where('organization_id',$org)->where('status','active')->get()->filter(fn($c)=>LaborControl::authority($r->user(),$org,'geo.configure',$c->employer_entity_id,$c->id));
  abort_unless($canPolicy||$centers->isNotEmpty(),403);
  $points=DB::table('labor_points')->where('organization_id',$org)->whereIn('center_id',$centers->pluck('id'))->where('status','active')->get();
  $policy=LaborGeolocation::policy($org);$circles=DB::table('labor_geo_circles')->where('organization_id',$org)->whereIn('center_id',$centers->pluck('id'))->orderByDesc('id')->limit(30)->get();
  return view('labor.geo.index',compact('org','canPolicy','centers','points','policy','circles'));
 }
 public function save(Request $r,int $org){
  $r->validate(['operation'=>'required|in:policy,fence']);$s=app(LaborGeolocation::class);
  $r->input('operation')==='policy'?$s->configure($r->user(),$org,$r->all()):$s->fence($r->user(),$org,$r->all());
  if($r->expectsJson())return response()->json(['confirmed'=>true,'message'=>'Configuración geográfica guardada.','redirect'=>route('labor.flow.geo',$org)]);
  return redirect()->route('labor.flow.geo',$org)->with('status','Configuración guardada. Los marcajes anteriores conservan su ubicación y versión.');
 }
}
