<?php
namespace App\Attendance\Offline;
use App\Attendance\{LaborControl,LaborTerminals,LaborCenters,LaborAttendanceState};
use App\Attendance\Incidents\{AdjustedJourney,EffectiveAttendance};
use App\Attendance\Schedules\ScheduleProjection;
use App\Models\User;
use App\Attendance\Security\Authorization;
use Illuminate\Support\Facades\{DB,Validator};
use Illuminate\Support\Str;
use Carbon\CarbonImmutable as Time;
final class OfflineAuthorization {
 public function terminal(User $u,int $org,int $id,bool $online=true):object {
  $t=LaborControl::row('labor_terminals',$org,$id);abort_unless($t->owner_user_id===$u->id&&$t->mode==='portable',403);LaborControl::actor($u,true);
  if($online)return LaborTerminals::live($t);
  abort_if($t->revoked_at,403,'Terminal revocada. Conserva pendientes para recuperación autorizada.');LaborControl::require($u,$org,'terminal.operate',$t->employer_entity_id,$t->center_id);
  $c=LaborControl::row('labor_centers',$org,$t->center_id);$p=LaborControl::row('labor_points',$org,$t->point_id);$a=LaborControl::row('labor_plate_assignments',$org,$t->plate_assignment_id);abort_unless($c->status==='active'&&$p->status==='active'&&!$a->closed_at,403,'El lugar requiere revisión.');return $t;
 }
 public function roster(User $u,int $org,int $terminal):array {
  LaborControl::enabled($org,'terminals_enabled');return DB::transaction(function()use($u,$org,$terminal){$t=$this->terminal($u,$org,$terminal);$c=LaborControl::row('labor_centers',$org,$t->center_id);$rows=[];
   foreach(DB::table('employments')->where('organization_id',$org)->where('status','confirmed')->orderBy('id')->get() as $p){if(!LaborControl::authority($u,$org,'terminal.assist',$p->employer_entity_id,$t->center_id,$p->employee_id,employment:$p->id))continue;
    try{$p=LaborControl::period($org,$p->employee_id,$p->id);LaborCenters::authorize($p,$c);$e=LaborControl::row('employees',$org,$p->employee_id);$i=LaborControl::row('employee_access_identifiers',$org,$e->identifier_id);abort_unless($e->status==='open'&&$i->status!=='disabled',403);
     $state=LaborAttendanceState::snapshot($org,$e->id,$p);$effective=app(EffectiveAttendance::class)->state($org,$p);$schedule=$effective['entry']['schedule']['snapshot']??app(ScheduleProjection::class)->resolve($org,$p,Time::now('UTC'));
     $rows[]=['employment_id'=>$p->id,'employee_id'=>$e->id,'employer_entity_id'=>$p->employer_entity_id,'name'=>$e->display_name,'number'=>$i->employee_number,'timezone'=>$p->calendar_timezone,'state'=>$state,'schedule'=>$schedule,'occurrences'=>app(ScheduleProjection::class)->offlineOccurrences($org,$p,Time::now('UTC')),'valid_until'=>$p->ends_on?Time::parse($p->ends_on,$p->calendar_timezone)->endOfDay()->utc()->toIso8601String():null];
    }catch(\Symfony\Component\HttpKernel\Exception\HttpException $e){if(!in_array($e->getStatusCode(),[403,404]))throw $e;}
   }return ['terminal_id'=>$t->id,'organization_id'=>$org,'center_id'=>$t->center_id,'point_id'=>$t->point_id,'center'=>$c->name,'point'=>LaborControl::row('labor_points',$org,$t->point_id)->name,'roster'=>$rows,'server_now'=>Time::now('UTC')->toIso8601String()];
  },3);
 }
 public function prepare(User $u,int $org,int $terminal,array $data):array {
  LaborControl::enabled($org,'offline_enabled');$d=Validator::make($data,['device_id'=>'required|uuid','employment_ids'=>'required|array|min:1|max:100','employment_ids.*'=>'integer|distinct','hours'=>'sometimes|integer|between:1,24'])->validate();
  return DB::transaction(function()use($u,$org,$terminal,$d){$t=$this->terminal($u,$org,$terminal);$authority=LaborControl::require($u,$org,'terminal.offline.prepare',$t->employer_entity_id,$t->center_id);$roster=$this->roster($u,$org,$terminal);$ids=array_map('intval',$d['employment_ids']);sort($ids);$selected=collect($roster['roster'])->whereIn('employment_id',$ids)->values()->all();abort_unless(count($selected)===count($ids),403,'La preparación contiene relaciones fuera del ámbito vigente.');
   $now=Time::now('UTC');$until=$now->addHours($d['hours']??min(24,max(1,(int)config('attendance.offline_hours',12))));$capRefs=[];
   $v2=false;
   foreach($selected as $row)foreach(['terminal.assist','terminal.operate','terminal.offline.prepare'] as $cap){
    $a=LaborControl::require($u,$org,$cap,$row['employer_entity_id'],$t->center_id,$cap==='terminal.assist'?$row['employee_id']:null,$cap==='terminal.assist'?$row['employment_id']:null);
    $end=Authorization::until($a);if($end!==null)$until=$until->min(Time::parse($end));
    $proof=Authorization::proof($a);$capRefs[$a->id]=['id'=>$a->id,'capability'=>$a->capability,'expires_at'=>$a->expires_at,'provenance'=>$proof];
    $v2=$v2||($a->origin_kind??'individual_legacy')==='profile_projection'||$a->expires_at===null;
   }
   // Existing v1 packages are never rewritten. New v2 packages carry the concrete sources.
   if(!$v2)foreach($capRefs as &$ref)unset($ref['provenance']);unset($ref);
   abort_unless($until->gt($now),403);$uuid=(string)Str::uuid();$package=['protocol'=>$v2?'acerca-offline-2':'acerca-offline-1','authorization_uuid'=>$uuid,'device_id'=>strtolower($d['device_id']),'organization_id'=>$org,'terminal_id'=>$terminal,'actor_user_id'=>$u->id,'actor_name'=>$u->name,'center_id'=>$t->center_id,'point_id'=>$t->point_id,'center'=>$roster['center'],'point'=>$roster['point'],'issued_at'=>$now->toIso8601String(),'expires_at'=>$until->utc()->toIso8601String(),'capabilities'=>array_values($capRefs),'roster'=>$selected,'state_policy'=>'provisional-only','location_provenance'=>'resident_terminal_not_worker_phone'];
   $json=\App\Attendance\Schedules\ScheduleDefinition::json($package);$digest=hash('sha256',$json);$signature=hash_hmac('sha256',($v2?'offline-package-v2:':'offline-package-v1:').$digest,(string)config('app.key'));
   DB::table('labor_offline_authorizations')->insert(['organization_id'=>$org,'terminal_id'=>$terminal,'actor_user_id'=>$u->id,'device_id'=>$package['device_id'],'authorization_uuid'=>$uuid,'package_json'=>$json,'package_digest'=>$digest,'signature'=>$signature,'issued_at'=>$now,'expires_at'=>$until]);foreach($capRefs as $ref)Authorization::record($u,$org,Authorization::read('labor_authorities',$org,$ref['id']),'offline.prepare',$terminal,$uuid);LaborControl::audit($org,$u->id,'offline.prepared',$terminal,['count'=>count($selected),'expires_at'=>$package['expires_at']]);return ['package'=>$package,'digest'=>$digest,'signature'=>$signature,'server_now'=>$now->toIso8601String()];
  },3);
 }
 public function load(int $org,string $uuid,string $digest,string $signature):object {
  LaborControl::enabled($org,'offline_enabled');$a=DB::table('labor_offline_authorizations')->where('organization_id',$org)->where('authorization_uuid',$uuid)->first();abort_unless($a&&hash_equals($a->package_digest,$digest)&&hash_equals($a->signature,$signature),403,'La autorización histórica no coincide.');return $a;
 }
 public function current(User $u,object $a,?int $employment=null,bool $capture=false):void {
  $package=json_decode($a->package_json,true,flags:JSON_THROW_ON_ERROR);abort_unless(in_array($package['protocol'],['acerca-offline-1','acerca-offline-2'],true),403);
  foreach($package['capabilities'] as $ref){$source=Authorization::read('labor_authorities',$a->organization_id,(int)$ref['id'],true);abort_unless($source&&(int)$source->user_id===$u->id&&$source->capability===$ref['capability']&&Authorization::live($source,true),403,'La fuente de esta preparación ya no autoriza. Conserva la evidencia para recuperación.');if($package['protocol']==='acerca-offline-2'){abort_unless(isset($ref['provenance'])&&$ref['provenance']['authority_id']===$source->id,403);if($source->origin_kind==='profile_projection'){$nowProof=Authorization::proof($source);foreach(['source_id','assignment_id','membership_id','profile_id','issued_version_id'] as $key)abort_unless(($ref['provenance'][$key]??null)===($nowProof[$key]??null),403);}}}
  $t=$this->terminal($u,$a->organization_id,$a->terminal_id,false);abort_unless($a->actor_user_id===$u->id,403);abort_if(DB::table('labor_offline_revocations')->where('authorization_id',$a->id)->exists(),403,'Preparación revocada. Usa recuperación autorizada.');LaborControl::require($u,$a->organization_id,'terminal.offline.prepare',$t->employer_entity_id,$t->center_id);
  if($capture)abort_if(Time::parse($a->expires_at)->lte(now()),403,'Preparación vencida. Los pendientes se conservan.');
  if($employment){$p=LaborControl::row('employments',$a->organization_id,$employment);LaborControl::require($u,$a->organization_id,'terminal.assist',$p->employer_entity_id,$t->center_id,$p->employee_id,employment:$p->id);LaborControl::period($a->organization_id,$p->employee_id,$p->id);$e=LaborControl::row('employees',$a->organization_id,$p->employee_id);$identifier=LaborControl::row('employee_access_identifiers',$a->organization_id,$e->identifier_id);abort_unless($e->status==='open'&&$identifier->status!=='disabled',403);LaborCenters::authorize($p,LaborControl::row('labor_centers',$a->organization_id,$t->center_id));}
 }
 public function resume(User $u,int $org,array $data):array {
  $a=$this->load($org,(string)($data['authorization_uuid']??''),(string)($data['digest']??''),(string)($data['signature']??''));return DB::transaction(function()use($u,$a){$this->current($u,$a,capture:true);$package=json_decode($a->package_json,true);$allowed=[];foreach($package['roster'] as $p){try{$this->current($u,$a,$p['employment_id'],true);$allowed[]=$p['employment_id'];}catch(\Symfony\Component\HttpKernel\Exception\HttpException $e){if($e->getStatusCode()!==403)throw $e;}}return ['server_now'=>Time::now('UTC')->toIso8601String(),'expires_at'=>$package['expires_at'],'allowed_employments'=>$allowed,'actor_user_id'=>$u->id];},3);
 }
 public function revoke(User $u,int $org,int $id,string $reason):void {
  Validator::make(['reason'=>$reason],['reason'=>'required|string|min:8|max:500'])->validate();DB::transaction(function()use($u,$org,$id,$reason){$a=LaborControl::row('labor_offline_authorizations',$org,$id);$t=LaborControl::row('labor_terminals',$org,$a->terminal_id);LaborControl::require($u,$org,'terminal.offline.prepare',$t->employer_entity_id,$t->center_id);DB::table('labor_offline_revocations')->insertOrIgnore(['organization_id'=>$org,'authorization_id'=>$id,'actor_user_id'=>$u->id,'reason'=>$reason,'created_at'=>now()]);});
 }
}
