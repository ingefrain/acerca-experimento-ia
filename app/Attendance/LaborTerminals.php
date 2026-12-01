<?php
namespace App\Attendance;
use App\Models\User;
use Illuminate\Support\Facades\{DB,Hash,RateLimiter,Validator};
final class LaborTerminals {
 public const CAPS=['terminal.operate','terminal.assist','terminal.pin'];
 public static function hash(string $s):string{return hash('sha256',$s);}
 public function activate(User $u,int $org,array $input):array {
  LaborControl::enabled($org,'terminals_enabled');$d=Validator::make($input,['point_id'=>'required|integer','label'=>'required|string|max:80','mode'=>'required|in:portable,kiosk','challenge_seconds'=>'required|integer|between:15,120'])->validate();
  return DB::transaction(function()use($u,$org,$d){
   $p=LaborControl::row('labor_points',$org,(int)$d['point_id'],false);$authority=LaborControl::require($u,$org,'terminal.operate',$p->employer_entity_id,$p->center_id);
   $c=LaborControl::row('labor_centers',$org,$p->center_id);$p=LaborControl::row('labor_points',$org,$p->id);abort_unless($c->status==='active'&&$p->status==='active',403);
   $a=DB::table('labor_plate_assignments')->where('organization_id',$org)->where('point_id',$p->id)->whereNull('closed_at')->orderByDesc('id')->lockForUpdate()->first();abort_unless($a,422,'Prepara primero una placa vigente para este punto.');
   $secret=LaborBinding::secret();$id=DB::table('labor_terminals')->insertGetId($d+['organization_id'=>$org,'employer_entity_id'=>$p->employer_entity_id,'center_id'=>$p->center_id,'plate_assignment_id'=>$a->id,'owner_user_id'=>$u->id,'secret_hash'=>self::hash($secret),'expires_at'=>now()->addHours(8),'created_at'=>now()]);
   \App\Attendance\Security\Authorization::record($u,$org,$authority,'terminal.activate',$id);LaborControl::audit($org,$u->id,'terminal.activated',$id,['mode'=>$d['mode']]);return ['id'=>$id,'secret'=>$secret];
  },3);
 }
 public static function authorize(int $org,string $secret):object {
  LaborControl::enabled($org,'terminals_enabled');
  $t=DB::table('labor_terminals')->where('organization_id',$org)->where('secret_hash',self::hash($secret))->lockForUpdate()->first();abort_unless($t,403,'Terminal no disponible.');return self::live($t);
 }
 public static function live(object $t):object {
  LaborControl::enabled($t->organization_id,'terminals_enabled');abort_if($t->revoked_at||strtotime($t->expires_at)<=now()->timestamp,403,'Terminal vencida o revocada. Solicita al responsable otra terminal.');
  $u=User::findOrFail($t->owner_user_id);LaborControl::require($u,$t->organization_id,'terminal.operate',$t->employer_entity_id,$t->center_id);
  $c=LaborControl::row('labor_centers',$t->organization_id,$t->center_id);$p=LaborControl::row('labor_points',$t->organization_id,$t->point_id);$a=LaborControl::row('labor_plate_assignments',$t->organization_id,$t->plate_assignment_id);
  abort_unless($c->status==='active'&&$p->status==='active'&&!$a->closed_at,403,'El lugar cambió o se cerró. Activa una terminal nueva.');return $t;
 }
 public function revoke(User $u,int $org,int $id):void {
  LaborControl::enabled($org,'terminals_enabled');DB::transaction(function()use($u,$org,$id){$t=LaborControl::row('labor_terminals',$org,$id);LaborControl::require($u,$org,'terminal.operate',$t->employer_entity_id,$t->center_id);DB::table('labor_terminals')->where('id',$id)->whereNull('revoked_at')->update(['revoked_at'=>now()]);LaborControl::audit($org,$u->id,'terminal.revoked',$id);},3);
 }
 public function pin(User $u,int $org,int $employment,string $pin,bool $own=false):void {
  LaborControl::enabled($org,'terminals_enabled');Validator::make(['pin'=>$pin],['pin'=>'required|regex:/\A[0-9]{6}\z/'])->validate();
  DB::transaction(function()use($u,$org,$employment,$pin,$own){
   $p=LaborControl::row('employments',$org,$employment,false);
   if($own){[$actor,$g,$l,$e]=LaborControl::own($u,$org,true);abort_unless($e->id===$p->employee_id,403);}else LaborControl::require($u,$org,'terminal.pin',$p->employer_entity_id,employee:$p->employee_id,employment:$p->id);
   $p=LaborControl::period($org,$p->employee_id,$p->id);$old=DB::table('labor_terminal_pins')->where('organization_id',$org)->where('employee_id',$p->employee_id)->lockForUpdate()->first();
   DB::table('labor_terminal_pins')->updateOrInsert(['organization_id'=>$org,'employee_id'=>$p->employee_id],['secret_hash'=>Hash::make($pin),'revision'=>($old?->revision??0)+1,'revoked_at'=>null,'updated_at'=>now()]);LaborControl::audit($org,$u->id,'terminal.pin_reset',$p->employee_id,['personal'=>$own]);
  },3);
 }
 public function revokePin(User $u,int $org,int $employment):void {
  LaborControl::enabled($org,'terminals_enabled');DB::transaction(function()use($u,$org,$employment){$p=LaborControl::row('employments',$org,$employment,false);LaborControl::require($u,$org,'terminal.pin',$p->employer_entity_id,employee:$p->employee_id,employment:$p->id);LaborControl::row('employments',$org,$employment);DB::table('labor_terminal_pins')->where('organization_id',$org)->where('employee_id',$p->employee_id)->update(['revoked_at'=>now()]);LaborControl::audit($org,$u->id,'terminal.pin_revoked',$p->employee_id);},3);
 }
 public function cancel(int $org,string $secret):void {
  DB::transaction(function()use($org,$secret){$t=self::authorize($org,$secret);DB::table('labor_terminal_contexts')->where('organization_id',$org)->where('terminal_id',$t->id)->whereNull('command_uuid')->where('expires_at','>',now())->update(['expires_at'=>now()]);},3);
 }
 public function identify(int $org,string $secret,array $input,string $ip):array {
  $this->cancel($org,$secret);
  LaborControl::enabled($org,'terminals_enabled');$d=Validator::make($input,['number'=>'required|string|max:32','pin'=>'required|regex:/\A[0-9]{6}\z/','employment_id'=>'nullable|integer'])->validate();
  // Attempts are charged outside the marking/identity transaction, including failed identifications.
  foreach(['ip:'.self::hash($ip)=>300,'terminal:'.self::hash($secret)=>120,'number:'.self::hash(strtoupper(trim($d['number'])))=>5] as $suffix=>$max){$key='terminal-pin:'.$org.':'.$suffix;abort_if(RateLimiter::tooManyAttempts($key,$max),429,'Espera cinco minutos o solicita asistencia al responsable.');RateLimiter::hit($key,300);}
  return DB::transaction(function()use($org,$secret,$d){
   $t=self::authorize($org,$secret);abort_unless($t->mode==='kiosk',403);
   $i=DB::table('employee_access_identifiers')->where('organization_id',$org)->where('employee_number',strtoupper(trim($d['number'])))->where('status','<>','disabled')->first();
   $e=$i?DB::table('employees')->where('organization_id',$org)->where('identifier_id',$i->id)->where('status','open')->first():null;
   $pin=$e?DB::table('labor_terminal_pins')->where('organization_id',$org)->where('employee_id',$e->id)->lockForUpdate()->first():null;
   $valid=Hash::check($d['pin'],$pin?->secret_hash??'$2y$04$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi.');abort_unless($pin&&!$pin->revoked_at&&$valid,403,'Número o PIN no disponible. Solicita asistencia al responsable.');
   RateLimiter::clear('terminal-pin:'.$org.':number:'.self::hash(strtoupper(trim($d['number']))));
   $periods=[];foreach(DB::table('employments')->where('organization_id',$org)->where('employee_id',$e->id)->where('status','confirmed')->get() as $candidate){try{$p=LaborControl::period($org,$e->id,$candidate->id);LaborCenters::authorize($p,LaborControl::row('labor_centers',$org,$t->center_id));$periods[]=$p;}catch(\Symfony\Component\HttpKernel\Exception\HttpException $ex){if($ex->getStatusCode()!==403)throw $ex;}}
   $p=isset($d['employment_id'])?collect($periods)->firstWhere('id',(int)$d['employment_id']):(count($periods)===1?$periods[0]:null);
   if(!$p){abort_unless(count($periods)>1,403,'Relación no disponible en este lugar.');return ['periods'=>array_map(fn($p)=>['id'=>$p->id,'label'=>'Relación desde '.$p->starts_on],$periods)];}
   return $this->makeContext($t,$e,$p,'pin',$pin->revision,null);
  },3);
 }
 public function assist(User $u,int $org,int $terminal,int $employment,string $reason):array {
  LaborControl::enabled($org,'terminals_enabled');Validator::make(['reason'=>$reason],['reason'=>'required|string|min:8|max:240'])->validate();
  return DB::transaction(function()use($u,$org,$terminal,$employment,$reason){
   $t=self::live(LaborControl::row('labor_terminals',$org,$terminal));abort_unless($t->owner_user_id===$u->id&&$t->mode==='portable',403);
   $p=LaborControl::row('employments',$org,$employment,false);LaborControl::require($u,$org,'terminal.assist',$p->employer_entity_id,$t->center_id,$p->employee_id,$p->id);$p=LaborControl::period($org,$p->employee_id,$p->id);$e=LaborControl::row('employees',$org,$p->employee_id);abort_unless($e->status==='open',403);LaborCenters::authorize($p,LaborControl::row('labor_centers',$org,$t->center_id));
   return $this->makeContext($t,$e,$p,'assisted',null,$reason);
  },3);
 }
 public function collectivePrincipal(User $u,int $org,int $terminal,int $employment,string $reason):array {
  LaborControl::enabled($org,'collective_enabled');$t=self::live(LaborControl::row('labor_terminals',$org,$terminal));abort_unless($t->owner_user_id===$u->id&&$t->mode==='portable',403);
  $p=LaborControl::row('employments',$org,$employment);LaborControl::require($u,$org,'terminal.assist',$p->employer_entity_id,$t->center_id,$p->employee_id,$p->id);LaborControl::period($org,$p->employee_id,$p->id);$e=LaborControl::row('employees',$org,$p->employee_id);$i=LaborControl::row('employee_access_identifiers',$org,$e->identifier_id);abort_unless($e->status==='open'&&$i->status!=='disabled',403);LaborCenters::authorize($p,LaborControl::row('labor_centers',$org,$t->center_id));
  return ['actor'=>$u,'employee'=>$e,'capture'=>['terminal_id'=>$t->id,'method'=>'assisted','author_user_id'=>$u->id,'reason'=>$reason]];
 }
 private function makeContext(object $t,object $e,object $p,string $method,?int $revision,?string $reason):array {
  DB::table('labor_terminal_contexts')->where('organization_id',$t->organization_id)->where('terminal_id',$t->id)->whereNull('command_uuid')->where('expires_at','>',now())->update(['expires_at'=>now()]);
  $token=LaborBinding::secret();DB::table('labor_terminal_contexts')->insert(['organization_id'=>$t->organization_id,'terminal_id'=>$t->id,'employee_id'=>$e->id,'employment_id'=>$p->id,'secret_hash'=>self::hash($token),'method'=>$method,'pin_revision'=>$revision,'reason'=>$reason,'expires_at'=>now()->addMinutes(2),'created_at'=>now()]);
  $a=LaborControl::row('labor_plate_assignments',$t->organization_id,$t->plate_assignment_id);$plate=LaborControl::row('labor_plates',$t->organization_id,$a->plate_id);
  return ['capture_context'=>$token,'context'=>LaborAttendance::context($t->organization_id,$e->id,0),'employment_id'=>$p->id,'plate'=>$plate->public_id,'plate_assignment_id'=>$a->id,'name'=>$e->display_name,'attendance'=>LaborAttendanceState::snapshot($t->organization_id,$e->id,$p),'geo'=>LaborGeolocation::context($t->organization_id,$p->id,$a->id,$t->center_id,$t->point_id),'schedule'=>$this->schedule($t->organization_id,$p)];
 }
 private function schedule(int $org,object $p):?string {
  if(!config('attendance.schedules_enabled'))return null;
  $s=app(\App\Attendance\Schedules\ScheduleProjection::class)->summary($org,$p);
  $clock=fn($v)=>$v?\Carbon\CarbonImmutable::parse($v)->setTimezone($s['timezone'])->format('d/m H:i'):'indeterminado';$duration=fn($v)=>$v===null?'no determinable':round($v/60,1).' min';
  return 'Previsto: '.$clock($s['planned_start']).' a '.$clock($s['planned_end']).'. Descanso registrado: '.$duration($s['closed_seconds']).'. En curso (estimado): '.$duration($s['open_seconds']).'. Restante: '.($s['complete']?$duration($s['remaining_seconds']):'no determinable').'. Exceso: '.$duration($s['excess_seconds']).'. Regreso '.$s['return_kind'].': '.$clock($s['return_at']).'. Información orientativa; no calcula nómina.';
 }
 /** The shared engine resolves this principal itself; controllers cannot supply a trusted worker or actor. */
 public function principal(int $org,string $secret,array $input):array {
  $t=self::authorize($org,$secret);$ctx=DB::table('labor_terminal_contexts')->where('organization_id',$org)->where('terminal_id',$t->id)->where('secret_hash',self::hash((string)($input['capture_context']??'')))->lockForUpdate()->first();
  abort_unless($ctx,403,'Identifica nuevamente al trabajador.');
  if($ctx->command_uuid)abort_unless(hash_equals($ctx->command_uuid,strtolower((string)$input['command_id'])),409,'Este contexto ya fue utilizado.');
  else abort_unless(strtotime($ctx->expires_at)>now()->timestamp,403,'Identificación vencida.');
  $e=LaborControl::row('employees',$org,$ctx->employee_id);abort_unless($e->status==='open',403);
  $identifier=LaborControl::row('employee_access_identifiers',$org,$e->identifier_id);abort_if($identifier->status==='disabled',403);
  abort_unless((int)$input['employment_id']===$ctx->employment_id&&(int)$input['plate_assignment_id']===$t->plate_assignment_id,403);
  $actor=null;
  if($ctx->method==='pin'){$pin=DB::table('labor_terminal_pins')->where('organization_id',$org)->where('employee_id',$e->id)->lockForUpdate()->first();abort_unless($t->mode==='kiosk'&&$pin&&!$pin->revoked_at&&$pin->revision===$ctx->pin_revision,403,'PIN revocado o cambiado.');}
  else {$actor=User::findOrFail($t->owner_user_id);abort_unless($t->mode==='portable',403);LaborControl::require($actor,$org,'terminal.assist',$t->employer_entity_id,$t->center_id,$e->id,$ctx->employment_id);}
  return ['actor'=>$actor,'employee'=>$e,'capture'=>['terminal_id'=>$t->id,'context_id'=>$ctx->id,'method'=>$ctx->method,'author_user_id'=>$actor?->id,'reason'=>$ctx->reason]];
 }
 public function challenge(User $u,int $org,int $id):array {
  return DB::transaction(function()use($u,$org,$id){$t=self::live(LaborControl::row('labor_terminals',$org,$id));abort_unless($t->owner_user_id===$u->id&&$t->mode==='portable',403);$token=LaborBinding::secret();DB::table('labor_terminal_challenges')->insert(['organization_id'=>$org,'terminal_id'=>$t->id,'secret_hash'=>self::hash($token),'expires_at'=>now()->addSeconds($t->challenge_seconds),'created_at'=>now()]);return ['token'=>$token,'expires_at'=>now()->addSeconds($t->challenge_seconds)->toIso8601String()];},3);
 }
 public static function resolveChallenge(int $org,string $token):array {
  LaborControl::enabled($org,'terminals_enabled');$c=DB::table('labor_terminal_challenges')->where('organization_id',$org)->where('secret_hash',self::hash($token))->first();abort_unless($c&&strtotime($c->expires_at)>now()->timestamp,409,'QR vencido. Solicita un QR nuevo.');$t=self::live(LaborControl::row('labor_terminals',$org,$c->terminal_id));return [$c,$t];
 }
 public static function challengeCapture(int $org,string $token,object $p,object $assignment,string $kind):array {
  [$c,$t]=self::resolveChallenge($org,$token);abort_unless($t->plate_assignment_id===$assignment->id,403);
  abort_if(DB::table('labor_terminal_captures')->where('organization_id',$org)->where('challenge_id',$c->id)->where('employee_id',$p->employee_id)->where('kind',$kind)->exists(),409,'Ya se recibió esa acción con este QR. Consulta tu historial.');
  return ['terminal_id'=>$t->id,'challenge_id'=>$c->id,'method'=>'dynamic_qr','author_user_id'=>null,'reason'=>null];
 }
 public static function captured(int $org,object $record,array $capture):void {
  $t=LaborControl::row('labor_terminals',$org,$capture['terminal_id']);$owner=User::findOrFail($t->owner_user_id);$a=LaborControl::require($owner,$org,'terminal.operate',$t->employer_entity_id,$t->center_id);\App\Attendance\Security\Authorization::record($owner,$org,$a,'terminal.capture',$record->id,$record->command_id);
  if($capture['method']==='assisted'){ $p=LaborControl::row('employments',$org,$record->employment_id);\App\Attendance\Security\Authorization::recordCapability($owner,$org,'terminal.assist','terminal.capture',$record->id,$p,$t->center_id,$record->command_id); }
  DB::table('labor_terminal_captures')->insert($capture+['organization_id'=>$org,'command_id'=>$record->id,'employee_id'=>$record->employee_id,'kind'=>$record->kind,'created_at'=>now()]);
  if(isset($capture['context_id']))DB::table('labor_terminal_contexts')->where('organization_id',$org)->where('id',$capture['context_id'])->update(['command_uuid'=>$record->command_id]);
 }
}
