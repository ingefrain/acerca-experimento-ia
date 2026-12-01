<?php
namespace App\Http\Controllers;
use App\Attendance\{LaborControl};
use App\Attendance\Incidents\IncidentAccess;
use App\Attendance\Offline\{OfflineAuthorization,OfflineReceiver,CollectiveCapture,OfflineReconciliation};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
final class LaborOfflineController extends Controller {
 private function enabled(int $org):void {LaborControl::enabled($org,'terminals_enabled');abort_unless(config('attendance.offline_enabled')||config('attendance.collective_enabled'),404);}
 public function index(Request $r,int $org){$this->enabled($org);return redirect('/laboral-offline/index.html#'.$org);}
 public function bootstrap(Request $r,int $org){$this->enabled($org);LaborControl::actor($r->user(),true);$terminals=DB::table('labor_terminals')->where('organization_id',$org)->where('owner_user_id',$r->user()->id)->where('mode','portable')->whereNull('revoked_at')->get(['id','center_id']);$safe=[];foreach($terminals as $t){try{app(OfflineAuthorization::class)->terminal($r->user(),$org,$t->id);$safe[]=['id'=>$t->id,'name'=>LaborControl::row('labor_centers',$org,$t->center_id,false)->name];}catch(\Symfony\Component\HttpKernel\Exception\HttpException $e){if(!in_array($e->getStatusCode(),[403,404]))throw $e;}}
 return response()->json(['csrf'=>csrf_token(),'actor_user_id'=>$r->user()->id,'terminals'=>$safe,'offline'=>(bool)config('attendance.offline_enabled'),'collective'=>(bool)config('attendance.collective_enabled')])->header('Cache-Control','no-store');}
 public function roster(Request $r,int $org,int $terminal){$this->enabled($org);return response()->json(app(OfflineAuthorization::class)->roster($r->user(),$org,$terminal))->header('Cache-Control','no-store');}
 public function prepare(Request $r,int $org,int $terminal){return response()->json(app(OfflineAuthorization::class)->prepare($r->user(),$org,$terminal,$r->all()))->header('Cache-Control','no-store');}
 public function collective(Request $r,int $org,int $terminal){return response()->json(app(CollectiveCapture::class)->execute($r->user(),$org,$terminal,$r->all()));}
 public function resume(Request $r,int $org){return response()->json(app(OfflineAuthorization::class)->resume($r->user(),$org,$r->all()))->header('Cache-Control','no-store');}
 public function sync(Request $r,int $org){return response()->json(app(OfflineReceiver::class)->receive($r->user(),$org,$r->all()));}
 public function recover(Request $r,int $org){return response()->json(app(OfflineReceiver::class)->receive($r->user(),$org,$r->all(),true));}
 public function revoke(Request $r,int $org){$r->validate(['authorization_id'=>'required|integer','reason'=>'required|string']);app(OfflineAuthorization::class)->revoke($r->user(),$org,$r->integer('authorization_id'),$r->input('reason'));return response()->json(['revoked'=>true]);}
 public function review(Request $r,int $org){LaborControl::enabled($org,'offline_enabled');$this->declarations($r,$org);return view('labor.offline-review',compact('org'));}
 public function declarations(Request $r,int $org){LaborControl::enabled($org,'offline_enabled');$periods=DB::table('employments')->where('organization_id',$org)->get()->filter(fn($p)=>IncidentAccess::allows($r->user(),$org,'adjustments.propose',$p)&&IncidentAccess::full($r->user(),$org,$p));abort_if($periods->isEmpty(),403);$rows=DB::table('labor_offline_declarations')->where('organization_id',$org)->whereIn('employment_id',$periods->pluck('id'))->orderByDesc('id')->limit(200)->get();$out=[];foreach($rows as $d){$receipt=app(OfflineReceiver::class)->receipt($d);if($receipt['status']==='incorporated')continue;$out[]=['id'=>$d->id,'employment_id'=>$d->employment_id,'name'=>DB::table('employees')->where('organization_id',$org)->where('id',$d->employee_id)->value('display_name'),'kind'=>$d->kind,'declared_at'=>$d->declared_at,'received_at'=>$d->received_at,'status'=>$receipt['status'],'reasons'=>json_decode($d->review_reasons_json,true)]+\App\Attendance\Offline\ReviewPresentation::context($d);}return response()->json(['items'=>$out,'groups'=>\App\Attendance\Offline\ReviewPresentation::groups($out),'limit'=>200])->header('Cache-Control','no-store');}
 public function preview(Request $r,int $org){return response()->json(app(OfflineReconciliation::class)->prepare($r->user(),$org,$r->all()));}
 public function resolve(Request $r,int $org){return response()->json(app(OfflineReconciliation::class)->resolve($r->user(),$org,$r->all()));}
}
