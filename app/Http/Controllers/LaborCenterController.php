<?php
namespace App\Http\Controllers;
use App\Attendance\{LaborControl,LaborCenters};
use App\Models\Organization;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
final class LaborCenterController extends Controller {
 public function index(Request $r,int $org) {
  $data=$this->data($r,$org);return view($data['center']?'labor.flow.center':'labor.flow.centers',$data);
 }
 public function data(Request $r,int $org):array {
  LaborControl::enabled($org,'centers_enabled');
  abort_unless(DB::table('labor_authorities')->where('organization_id',$org)->where('user_id',$r->user()->id)->whereIn('capability',['centers.manage','binding.manage','privacy.manage'])->get()->contains(fn($a)=>LaborControl::live($a)),403);
  $organization=Organization::withoutGlobalScope('tenant')->findOrFail($org);
  $employers=DB::table('employer_entities')->where('organization_id',$org)->get()->filter(fn($e)=>LaborControl::authority($r->user(),$org,'centers.manage',$e->id)||LaborControl::authority($r->user(),$org,'privacy.manage',$e->id));
  foreach($employers as $e)$e->label=DB::table('employer_identity_versions')->where('organization_id',$org)->where('employer_entity_id',$e->id)->orderByDesc('version')->value('legal_name');
  $centers=DB::table('labor_centers')->where('organization_id',$org)->get()->filter(fn($c)=>LaborControl::authority($r->user(),$org,'centers.manage',$c->employer_entity_id,$c->id));
  $points=DB::table('labor_points')->where('organization_id',$org)->whereIn('center_id',$centers->pluck('id'))->get();
  $plates=DB::table('labor_plates as p')->join('labor_plate_assignments as a',fn($j)=>$j->on('a.organization_id','=','p.organization_id')->on('a.plate_id','=','p.id'))->where('p.organization_id',$org)->whereNull('a.closed_at')->whereIn('a.center_id',$centers->pluck('id'))->select('p.*','a.point_id')->get();
  $selected=$r->route('center')?(int)$r->route('center'):null;if($selected)abort_unless($centers->contains('id',$selected),404);
  $allPeriods=DB::table('employments as p')->join('employees as e',fn($j)=>$j->on('e.organization_id','=','p.organization_id')->on('e.id','=','p.employee_id'))->where('p.organization_id',$org)->select('p.*','e.display_name')->get();
  $periods=$allPeriods->filter(fn($p)=>LaborControl::authority($r->user(),$org,'centers.manage',$p->employer_entity_id,$selected,employee:$p->employee_id,employment:$p->id));
  $can=fn($cap,$employer=null,$center=null)=>LaborControl::authority($r->user(),$org,$cap,$employer,$center);
  foreach($centers as $c){$c->label=DB::table('employer_identity_versions')->where('organization_id',$org)->where('employer_entity_id',$c->employer_entity_id)->orderByDesc('version')->value('legal_name');$c->workers=0;foreach($allPeriods->where('employer_entity_id',$c->employer_entity_id)->where('status','confirmed')->filter(fn($p)=>LaborControl::authority($r->user(),$org,'centers.manage',$p->employer_entity_id,$c->id,$p->employee_id,employment:$p->id)) as $p){$today=\Carbon\CarbonImmutable::now($p->calendar_timezone)->toDateString();if($p->starts_on>$today||($p->ends_on&&$p->ends_on<$today))continue;$policy=DB::table('labor_center_policies')->where('organization_id',$org)->where('employment_id',$p->id)->whereNull('closed_at')->first();if($policy&&($policy->mode==='any_active'||DB::table('labor_center_assignments')->where('organization_id',$org)->where('employment_id',$p->id)->where('center_id',$c->id)->whereNull('revoked_at')->where('starts_on','<=',$today)->where(fn($q)=>$q->whereNull('ends_on')->orWhere('ends_on','>=',$today))->exists()))$c->workers++;}}
  $center=$selected?$centers->firstWhere('id',$selected):null;
  $geo=null;
  if($center&&config('attendance.geolocation_enabled')&&$can('geo.configure',$center->employer_entity_id,$center->id)){
   $policy=\App\Attendance\LaborGeolocation::policy($org);$missing=0;$geoPoints=$points->where('center_id',$center->id)->where('status','active');
   foreach($geoPoints as $point){$circle=\App\Attendance\LaborGeolocation::circle($org,$center->id,$point->id);if(!$circle||($policy&&($circle->radius<$policy->min_radius||$circle->radius>$policy->max_radius)))$missing++;}
   $geo=['required'=>$policy?->mode==='required','points'=>$geoPoints->count(),'missing'=>$missing];
  }

  $search=mb_substr(trim((string)$r->query('q','')),0,160);$filtered=$centers->filter(fn($c)=>($search===''||mb_stripos($c->name,$search)!==false)&&(!$r->filled('status')||$c->status===$r->query('status')))->sortBy('name')->values();$page=max(1,(int)$r->query('page',1));$listing=new \Illuminate\Pagination\LengthAwarePaginator($filtered->forPage($page,15),$filtered->count(),15,$page,['path'=>$r->url(),'query'=>$r->query()]);
  return compact('org','organization','employers','centers','points','plates','periods','can','center','listing','search','geo');

 }
 public function mutate(Request $r,int $org) {
  $d=$r->validate(['operation'=>'required|in:center,rename,close,point,plate,policy,assign','revision'=>'nullable|integer','reason'=>'nullable|string|max:240','employer_entity_id'=>'nullable|integer','center_id'=>'nullable|integer','point_id'=>'nullable|integer','plate_id'=>'nullable|integer','employment_id'=>'nullable|integer','name'=>'nullable|string|max:160','kind'=>'nullable|in:permanent,work','mode'=>'nullable|in:specific,any_active','starts_on'=>'nullable|date_format:Y-m-d','ends_on'=>'nullable|date_format:Y-m-d']);
  $s=app(LaborCenters::class);$u=$r->user();
  $result=match($d['operation']){
   'rename'=>$s->rename($u,$org,(int)($d['center_id']??0),$r->only('name','revision','reason')),
   'center'=>$s->create($u,$org,$r->only('employer_entity_id','kind','name')),
   'close'=>$s->close($u,$org,(int)($d['center_id']??0)),
   'point'=>$s->point($u,$org,(int)($d['center_id']??0),$d['name']??''),
   'plate'=>$s->plate($u,$org,(int)($d['point_id']??0),isset($d['plate_id'])?(int)$d['plate_id']:null),
   'policy'=>$s->policy($u,$org,(int)($d['employment_id']??0),$d['mode']??''),
   'assign'=>$s->assign($u,$org,(int)($d['employment_id']??0),(int)($d['center_id']??0),$d['starts_on']??'',$d['ends_on']??null),
  };
  if($r->expectsJson())return response()->json(['confirmed'=>true,'message'=>'Operación registrada; se conserva el historial.','redirect'=>$d['operation']==='center'?route('labor.flow.center',[$org,$result]):($r->filled('center_id')?route('labor.flow.center',[$org,(int)$r->input('center_id')]):route('labor.flow.centers',$org))]);
  return back()->with('status','Operación registrada; se conserva el historial.');
 }
 public function publicPlate(string $plate) {
  [$p,$a,$c,$point]=LaborCenters::publicPlate($plate);
  return view('labor.flow.plate',['org'=>$p->organization_id,'plate'=>$p,'assignment'=>$a,'center'=>$c,'point'=>$point]);
 }
 public function qr(string $plate) {
  LaborCenters::publicPlate($plate);
  return response(app(\App\Services\SmartLinkQrService::class)->png(route('labor.plate',$plate)),200,['Content-Type'=>'image/png','Cache-Control'=>'private, no-store']);
 }
}
