<?php
namespace App\Http\Controllers;
use App\Attendance\{LaborControl,LaborCenters,LaborTerminals,LaborAttendance,LaborAttendanceState};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Auth,DB,Hash,RateLimiter};
use Symfony\Component\HttpFoundation\Cookie;
final class LaborTerminalController extends Controller {
 public static function cookie(int $org):string{return 'acerca_terminal_'.$org;}
 private function cookieValue(Request $r,int $org):string {
  if($r->routeIs('labor.flow.terminal.kiosk*')){[$o,$secret]=array_pad(explode(':',(string)$r->cookie('acerca_labor_kiosk'),2),2,'');abort_unless((int)$o===$org,403);return $secret;}
  return (string)$r->cookie(self::cookie($org));
 }
 public function index(Request $r,int $org){
  LaborControl::enabled($org,'terminals_enabled');$centers=DB::table('labor_centers')->where('organization_id',$org)->where('status','active')->get()->filter(fn($c)=>LaborControl::authority($r->user(),$org,'terminal.operate',$c->employer_entity_id,$c->id));
  $pinPeriods=DB::table('employments')->where('organization_id',$org)->where('status','confirmed')->get()->filter(fn($p)=>LaborControl::authority($r->user(),$org,'terminal.pin',$p->employer_entity_id,employee:$p->employee_id));
  abort_unless($centers->isNotEmpty()||$pinPeriods->isNotEmpty(),403);
  foreach($pinPeriods as $p)$p->display_name=LaborControl::row('employees',$org,$p->employee_id,false)->display_name;
  $points=DB::table('labor_points')->where('organization_id',$org)->whereIn('center_id',$centers->pluck('id'))->where('status','active')->get();
  $terminals=DB::table('labor_terminals')->where('organization_id',$org)->whereIn('center_id',$centers->pluck('id'))->whereNull('revoked_at')->where('expires_at','>',now())->get();
  return view('labor.terminals.index',compact('org','points','centers','terminals','pinPeriods'));
 }
 public function activate(Request $r,int $org){
  $data=app(LaborTerminals::class)->activate($r->user(),$org,$r->all());$kiosk=$r->input('mode')==='kiosk';
  if($kiosk){Auth::guard('web')->logout();$r->session()->invalidate();$r->session()->regenerateToken();}
  $cookie=new Cookie($kiosk?'acerca_labor_kiosk':self::cookie($org),$kiosk?$org.':'.$data['secret']:$data['secret'],now()->addHours(8), '/',null,$r->isSecure(),true,false,'strict');
  return redirect()->route($kiosk?'labor.flow.terminal.kiosk':'labor.flow.terminal.show',[$org])->withCookie($cookie);
 }
 public function show(Request $r,int $org){
  return DB::transaction(function()use($r,$org){$t=LaborTerminals::authorize($org,$this->cookieValue($r,$org));$kiosk=$r->routeIs('labor.flow.terminal.kiosk');
   abort_unless(($kiosk&&$t->mode==='kiosk')||(!$kiosk&&$t->mode==='portable'&&$t->owner_user_id===$r->user()->id),403);
   $center=LaborControl::row('labor_centers',$org,$t->center_id);$point=LaborControl::row('labor_points',$org,$t->point_id);$periods=collect();
   if(!$kiosk)foreach(DB::table('employments')->where('organization_id',$org)->where('status','confirmed')->get() as $p){if(!LaborControl::authority($r->user(),$org,'terminal.assist',$p->employer_entity_id,$t->center_id,$p->employee_id))continue;try{$p=LaborControl::period($org,$p->employee_id,$p->id);LaborCenters::authorize($p,$center);$p->display_name=LaborControl::row('employees',$org,$p->employee_id)->display_name;$periods->push($p);}catch(\Symfony\Component\HttpKernel\Exception\HttpException $ex){if($ex->getStatusCode()!==403)throw $ex;}}
   return view('labor.terminals.screen',compact('org','t','kiosk','center','point','periods'));
  },3);
 }
 public function cancel(Request $r,int $org){app(LaborTerminals::class)->cancel($org,$this->cookieValue($r,$org));return response()->json(['cleared'=>true]);}
 public function identify(Request $r,int $org){return response()->json(app(LaborTerminals::class)->identify($org,$this->cookieValue($r,$org),$r->all(),(string)$r->ip()));}
 public function assist(Request $r,int $org){$t=LaborTerminals::authorize($org,$this->cookieValue($r,$org));return response()->json(app(LaborTerminals::class)->assist($r->user(),$org,$t->id,(int)$r->input('employment_id'),(string)$r->input('reason')));}
 public function mark(Request $r,int $org){
  $secret=$this->cookieValue($r,$org);if(!$r->routeIs('labor.flow.terminal.kiosk*')){$t=LaborTerminals::authorize($org,$secret);abort_unless($t->owner_user_id===$r->user()->id,403);}
  $record=app(LaborAttendance::class)->terminalMark($org,$secret,$r->only('context','command_id','employment_id','plate','plate_assignment_id','kind','declared_at','geo','capture_context'));
  return response()->json(['receipt'=>json_decode($record->receipt_json,true),'label'=>LaborAttendanceState::EVENTS[$record->kind],'result'=>$record->result,'geography'=>DB::table('labor_geo_evidence')->where('organization_id',$org)->where('command_id',$record->id)->value('evaluation')]);
 }
 public function challenge(Request $r,int $org){$t=LaborTerminals::authorize($org,$this->cookieValue($r,$org));$c=app(LaborTerminals::class)->challenge($r->user(),$org,$t->id);$url=route('labor.flow.terminal.scan',[$org,$c['token']]);return response()->json(['url'=>$url,'expires_at'=>$c['expires_at'],'image'=>'data:image/png;base64,'.base64_encode(app(\App\Services\SmartLinkQrService::class)->png($url))]);}
 public function scan(Request $r,int $org,string $token){return DB::transaction(function()use($org,$token){[$c,$t]=LaborTerminals::resolveChallenge($org,$token);$a=LaborControl::row('labor_plate_assignments',$org,$t->plate_assignment_id);$p=LaborControl::row('labor_plates',$org,$a->plate_id);return redirect()->route('labor.flow.mark.show',[$org,$p->public_id,'challenge'=>$token]);});}
 public function revoke(Request $r,int $org,int $terminal){app(LaborTerminals::class)->revoke($r->user(),$org,$terminal);return redirect()->route('labor.flow.terminal.index',$org)->with('status','Terminal revocada.');}
 public function pin(Request $r,int $org){$r->validate(['employment_id'=>'required|integer','operation'=>'required|in:set,revoke','pin'=>'required_if:operation,set|nullable|string']);$s=app(LaborTerminals::class);$r->input('operation')==='revoke'?$s->revokePin($r->user(),$org,(int)$r->input('employment_id')):$s->pin($r->user(),$org,(int)$r->input('employment_id'),(string)$r->input('pin'));return back()->with('status','Factor laboral actualizado. La contraseña global se conserva.');}
 public function exitForm(Request $r,int $org){return view('labor.terminals.exit',compact('org'));}
 public function exit(Request $r,int $org){
  [$o,$secret]=array_pad(explode(':',(string)$r->cookie('acerca_labor_kiosk'),2),2,'');abort_unless((int)$o===$org,403);
  $key='terminal-exit:'.$org.':'.hash('sha256',$secret);abort_if(RateLimiter::tooManyAttempts($key,5),429);RateLimiter::hit($key,300);
  $t=DB::table('labor_terminals')->where('organization_id',$org)->where('secret_hash',LaborTerminals::hash($secret))->first();abort_unless($t,403);$u=\App\Models\User::findOrFail($t->owner_user_id);
  abort_unless(Hash::check((string)$r->input('current_password'),$u->password),403,'El responsable debe confirmar su contraseña para cerrar la terminal.');
  DB::table('labor_terminals')->where('id',$t->id)->whereNull('revoked_at')->update(['revoked_at'=>now()]);LaborControl::audit($org,$u->id,'terminal.closed',$t->id);
  $r->session()->invalidate();$r->session()->regenerateToken();return redirect()->route('login')->withCookie(new Cookie('acerca_labor_kiosk',null,1,'/',null,$r->isSecure(),true,false,'strict'));
 }
}
