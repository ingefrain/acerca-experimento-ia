<?php
namespace App\Attendance;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\{DB,Validator};
final class LaborCenters {
 public function create(User $u,int $org,array $input):int {
  LaborControl::enabled($org,'centers_enabled');$d=Validator::make($input,['employer_entity_id'=>'required|integer','kind'=>'required|in:permanent,work','name'=>'required|string|max:160'])->validate();
  return DB::transaction(function()use($u,$org,$d){
   LaborControl::actor($u,true);LaborControl::require($u,$org,'centers.manage',(int)$d['employer_entity_id']);
   $e=LaborControl::row('employer_entities',$org,(int)$d['employer_entity_id']);abort_unless($e->status==='active',409);
   $id=DB::table('labor_centers')->insertGetId($d+['organization_id'=>$org,'created_at'=>now()]);LaborControl::audit($org,$u->id,'center.created',$id);return $id;
  },3);
 }
 public function rename(User $u,int $org,int $id,array $input):void {
  LaborControl::enabled($org,'centers_enabled');$d=Validator::make($input,['name'=>'required|string|max:160','revision'=>'required|integer|min:1','reason'=>'required|string|min:8|max:240'])->validate();
  DB::transaction(function()use($u,$org,$id,$d){LaborControl::actor($u,true);$c=LaborControl::row('labor_centers',$org,$id,false);LaborControl::require($u,$org,'centers.manage',$c->employer_entity_id,$id);$c=LaborControl::row('labor_centers',$org,$id);abort_unless((int)$c->revision===(int)$d['revision'],409,'La obra cambió. Consulta su ficha antes de repetir la corrección.');
   if($c->name===$d['name'])return;
   DB::table('labor_centers')->where('organization_id',$org)->where('id',$id)->update(['name'=>$d['name'],'revision'=>$c->revision+1]);
   LaborControl::audit($org,$u->id,'center.name_corrected',$id,['before'=>$c->name,'after'=>$d['name'],'reason'=>$d['reason'],'previous_revision'=>$c->revision,'revision'=>$c->revision+1]);
  },3);
 }
 public function close(User $u,int $org,int $id):void {
  LaborControl::enabled($org,'centers_enabled');
  DB::transaction(function()use($u,$org,$id){
   LaborControl::actor($u,true);$c=LaborControl::row('labor_centers',$org,$id,false);
   LaborControl::require($u,$org,'centers.manage',$c->employer_entity_id,$c->id);
   $c=LaborControl::row('labor_centers',$org,$id);
   if($c->status!=='closed') {DB::table('labor_centers')->where('id',$id)->update(['status'=>'closed','closed_at'=>now(),'revision'=>$c->revision+1]);LaborControl::audit($org,$u->id,'center.closed',$id);}
  },3);
 }
 public function point(User $u,int $org,int $center,string $name):int {
  LaborControl::enabled($org,'centers_enabled');Validator::make(['name'=>$name],['name'=>'required|string|max:160'])->validate();
  return DB::transaction(function()use($u,$org,$center,$name){
   LaborControl::actor($u,true);$c=LaborControl::row('labor_centers',$org,$center,false);LaborControl::require($u,$org,'centers.manage',$c->employer_entity_id,$center);
   $c=LaborControl::row('labor_centers',$org,$center);abort_unless($c->status==='active',409);
   $id=DB::table('labor_points')->insertGetId(['organization_id'=>$org,'employer_entity_id'=>$c->employer_entity_id,'center_id'=>$center,'name'=>$name,'created_at'=>now()]);LaborControl::audit($org,$u->id,'point.created',$id);return $id;
  },3);
 }
 public function plate(User $u,int $org,int $point,?int $plate=null):object {
  LaborControl::enabled($org,'centers_enabled');
  return DB::transaction(function()use($u,$org,$point,$plate){
   LaborControl::actor($u,true);$p=LaborControl::row('labor_points',$org,$point,false);
   LaborControl::require($u,$org,'centers.manage',$p->employer_entity_id,$p->center_id);
   if($plate){
    // Reassignment requires authority over both old and new destinations.
    $old=DB::table('labor_plate_assignments')->where('organization_id',$org)->where('plate_id',$plate)->whereNull('closed_at')->first();
    abort_unless($old,404);LaborControl::require($u,$org,'centers.manage',$old->employer_entity_id,$old->center_id);
   }
   $centers=array_unique([$p->center_id,$old->center_id??$p->center_id]);sort($centers);
   foreach($centers as $center)$locked=LaborControl::row('labor_centers',$org,$center);
   $c=LaborControl::row('labor_centers',$org,$p->center_id);
   $p=LaborControl::row('labor_points',$org,$point);abort_unless($c->status==='active'&&$p->status==='active',409);
   if(!$plate)$plate=DB::table('labor_plates')->insertGetId(['organization_id'=>$org,'public_id'=>bin2hex(random_bytes(20)),'created_at'=>now()]);
   $plateRow=LaborControl::row('labor_plates',$org,$plate);
   if(isset($old)){
    $current=DB::table('labor_plate_assignments')->where('organization_id',$org)->where('plate_id',$plate)->whereNull('closed_at')->lockForUpdate()->first();
    abort_unless($current&&$current->id===$old->id,409,'La placa cambió de destino; actualiza antes de reasignarla.');
    DB::table('labor_plate_assignments')->where('id',$old->id)->update(['closed_at'=>now()]);
   }
   $id=DB::table('labor_plate_assignments')->insertGetId(['organization_id'=>$org,'employer_entity_id'=>$p->employer_entity_id,'center_id'=>$p->center_id,'point_id'=>$p->id,'plate_id'=>$plate,'starts_at'=>now()]);
   LaborControl::audit($org,$u->id,'plate.assigned',$id,['plate_id'=>$plate]);
   return $plateRow;
  },3);
 }
 public function policy(User $u,int $org,int $employment,string $mode):int {
  LaborControl::enabled($org,'centers_enabled');abort_unless(in_array($mode,['specific','any_active'],true),422);
  return DB::transaction(function()use($u,$org,$employment,$mode){
   LaborControl::actor($u,true);$p=LaborControl::row('employments',$org,$employment,false);
   LaborControl::require($u,$org,'centers.manage',$p->employer_entity_id,employee:$p->employee_id,employment:$p->id);
   $p=LaborControl::row('employments',$org,$employment);
   DB::table('labor_center_policies')->where('organization_id',$org)->where('employment_id',$employment)->whereNull('closed_at')->update(['closed_at'=>now()]);
   $id=DB::table('labor_center_policies')->insertGetId(['organization_id'=>$org,'employer_entity_id'=>$p->employer_entity_id,'employee_id'=>$p->employee_id,'employment_id'=>$employment,'mode'=>$mode,'created_at'=>now()]);
   LaborControl::audit($org,$u->id,'center.policy_changed',$id,['mode'=>$mode]);return $id;
  },3);
 }
 public function assign(User $u,int $org,int $employment,int $center,string $start,?string $end=null):int {
  LaborControl::enabled($org,'centers_enabled');Validator::make(['start'=>$start,'end'=>$end],['start'=>'required|date_format:Y-m-d','end'=>'nullable|date_format:Y-m-d|after_or_equal:start'])->validate();
  return DB::transaction(function()use($u,$org,$employment,$center,$start,$end){
   LaborControl::actor($u,true);$p=LaborControl::row('employments',$org,$employment,false);
   LaborControl::require($u,$org,'centers.manage',$p->employer_entity_id,$center,$p->employee_id,$p->id);
   $p=LaborControl::row('employments',$org,$employment);$c=LaborControl::row('labor_centers',$org,$center);
   abort_unless($p->employer_entity_id===$c->employer_entity_id&&$c->status==='active',403);
   $id=DB::table('labor_center_assignments')->insertGetId(['organization_id'=>$org,'employer_entity_id'=>$p->employer_entity_id,'employee_id'=>$p->employee_id,'employment_id'=>$employment,'center_id'=>$center,'starts_on'=>$start,'ends_on'=>$end,'created_at'=>now()]);
   LaborControl::audit($org,$u->id,'center.employee_assigned',$id);return $id;
  },3);
 }
 public function revokeAssignment(User $u,int $org,int $id):void {
  LaborControl::enabled($org,'centers_enabled');DB::transaction(function()use($u,$org,$id){
   LaborControl::actor($u,true);$a=LaborControl::row('labor_center_assignments',$org,$id,false);
   LaborControl::require($u,$org,'centers.manage',$a->employer_entity_id,$a->center_id,$a->employee_id,$a->employment_id);
   LaborControl::row('employments',$org,$a->employment_id);
   $a=LaborControl::row('labor_center_assignments',$org,$id);if(!$a->revoked_at){DB::table('labor_center_assignments')->where('id',$id)->update(['revoked_at'=>now()]);LaborControl::audit($org,$u->id,'center.assignment_revoked',$id);}
  },3);
 }
 public static function authorize(object $p,object $c):array {
  abort_unless($c->status==='active'&&$p->employer_entity_id===$c->employer_entity_id,403,'Centro cerrado o incompatible. Reporta la incidencia al responsable.');
  $policy=DB::table('labor_center_policies')->where('organization_id',$p->organization_id)->where('employment_id',$p->id)->whereNull('closed_at')->lockForUpdate()->first();
  abort_unless($policy,403,'Falta configurar tus centros permitidos. Solicita al responsable la política de tu relación.');
  if($policy->mode==='any_active')return [$policy,null];
  $today=CarbonImmutable::now($p->calendar_timezone)->toDateString();
  $a=DB::table('labor_center_assignments')->where('organization_id',$p->organization_id)->where('employment_id',$p->id)->where('center_id',$c->id)->whereNull('revoked_at')->where('starts_on','<=',$today)->where(fn($q)=>$q->whereNull('ends_on')->orWhere('ends_on','>=',$today))->orderByDesc('id')->lockForUpdate()->first();
  abort_unless($a,403,'No tienes una asignación vigente a este centro. Solicita revisión; esto no registra una ausencia.');
  return [$policy,$a];
 }
 public static function publicPlate(string $opaque):array {
  abort_unless(LaborPolicy::enabled()&&config('attendance.centers_enabled',false)===true,404);
  abort_unless(preg_match('/\A[a-f0-9]{40}\z/',$opaque),404);
  $p=DB::table('labor_plates')->where('public_id',$opaque)->first();abort_unless($p,404);LaborControl::enabled($p->organization_id,'centers_enabled');
  $a=DB::table('labor_plate_assignments')->where('organization_id',$p->organization_id)->where('plate_id',$p->id)->whereNull('closed_at')->first();abort_unless($a,404);
  $c=LaborControl::row('labor_centers',$p->organization_id,$a->center_id,false);$point=LaborControl::row('labor_points',$p->organization_id,$a->point_id,false);
  return [$p,$a,$c,$point];
 }
}
