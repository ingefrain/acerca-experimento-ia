<?php
namespace App\Attendance\Schedules;
use App\Attendance\LaborControl;
use App\Models\User;
use Carbon\CarbonImmutable as Time;
use Illuminate\Support\Facades\{DB,Crypt,Validator};

/** All management commands use one organization lock, then ordered employment locks. */
final class LaborSchedules {
 private function canonical(array $v):array {foreach($v as &$x)if(is_array($x))$x=$this->canonical($x);unset($x);if(!array_is_list($v))ksort($v);return $v;}
 private function hash(array $v):string{return hash('sha256',ScheduleDefinition::json($this->canonical($v)));}
 private function revision(int $org):string {
  return $this->hash(['templates'=>DB::table('labor_schedule_templates')->where('organization_id',$org)->orderBy('id')->get(['id','revision','archived_at'])->toArray(),'change'=>DB::table('labor_schedule_changes')->where('organization_id',$org)->max('id')]);
 }
 public function preview(User $u,int $org,array $data):array {
  return DB::transaction(function()use($u,$org,$data){$this->check($u,$org,$data);$ids=$data['employment_ids']??[];$people=DB::table('employments as p')->join('employees as e',fn($j)=>$j->on('e.organization_id','=','p.organization_id')->on('e.id','=','p.employee_id'))->where('p.organization_id',$org)->whereIn('p.id',$ids)->orderBy('p.id')->get(['e.display_name','p.starts_on']);
   $preserved=DB::table('labor_schedule_assignments')->where('organization_id',$org)->whereIn('employment_id',$ids)->where('layer','exception')->whereNull('superseded_at')->when(isset($data['valid_from']),fn($q)=>$q->where(fn($q)=>$q->whereNull('valid_until')->orWhere('valid_until','>',$data['valid_from'])))->distinct()->count('employment_id');
   $seal=['org'=>$org,'actor'=>$u->id,'expires'=>now()->addMinutes(10)->timestamp,'hash'=>$this->hash($data),'revision'=>$this->revision($org)];
   return ['token'=>Crypt::encryptString(ScheduleDefinition::json($seal)),'people'=>$people,'count'=>count($ids),'exceptions_preserved'=>$preserved,'from'=>$data['valid_from']??null,'until'=>$data['valid_until']??null,'notice'=>'Las jornadas abiertas conservarán su horario y bolsa. Las excepciones existentes permanecen.'];
  });
 }
 private function check(User $u,int $org,array $d,bool $replay=false):array {
  LaborControl::enabled($org,'schedules_enabled');LaborControl::actor($u,true);
  Validator::make($d,['command_id'=>'required|uuid','action'=>'required|in:save,draft,assign,exception,cancel,archive,policy','employment_ids'=>'sometimes|array|max:200','employment_ids.*'=>'integer|min:1|distinct','reason'=>'required|string|max:240'])->validate();
  $action=$d['action'];if(in_array($action,['draft','archive','policy'])&&!empty($d['employment_ids']))ScheduleDefinition::invalid('Esta operación no asigna trabajadores.');$ids=array_map('intval',$d['employment_ids']??[]);sort($ids);$periods=[];
  if(in_array($action,['save','draft','archive']))ScheduleAccess::require($u,$org,'schedules.manage');
  if($action==='policy')ScheduleAccess::require($u,$org,'schedules.policy');
  if(in_array($action,['assign','exception','cancel'])&&!$ids)ScheduleDefinition::invalid('Selecciona por lo menos una relación laboral.');
  if(in_array($action,['exception','cancel'])&&count($ids)!==1)ScheduleDefinition::invalid('La excepción es individual.');
  foreach($ids as $id){$p=LaborControl::row('employments',$org,$id);ScheduleAccess::require($u,$org,'schedules.assign',$p);$periods[]=$p;}
  if(in_array($action,['save','draft','exception']))ScheduleDefinition::normalize($d['definition']??[]);
  if(isset($d['template_id'])){
   $t=LaborControl::row('labor_schedule_templates',$org,(int)$d['template_id']);abort_if(!$replay&&$t->archived_at&&$action!=='archive',409,'Este horario está archivado.');
   abort_unless($replay||(isset($d['expected_revision'])&&(int)$d['expected_revision']===(int)$t->revision),409,'El horario cambió. Vuelve a revisar.');
  }
  if($action==='assign'){$v=LaborControl::row('labor_schedule_versions',$org,(int)($d['version_id']??0));abort_unless($v->kind==='template'&&$v->sealed_at,422);$t=LaborControl::row('labor_schedule_templates',$org,$v->template_id);abort_if(!$replay&&$t->archived_at,409);}
  if(!$replay&&($periods||$action==='policy')){
   Validator::make($d,['valid_from'=>'required|date_format:Y-m-d','valid_until'=>'nullable|date_format:Y-m-d|after:valid_from'])->validate();
   foreach($periods as $p){$this->dates($org,$p,$d['valid_from'],$d['valid_until']??null);}
   if($action==='policy'){
    $zones=DB::table('employments')->where('organization_id',$org)->where('status','confirmed')->distinct()->pluck('calendar_timezone');
    if($zones->isEmpty())$zones=collect(['America/Mexico_City']);
    foreach($zones as $zone)if($d['valid_from']<=Time::now($zone)->toDateString())ScheduleDefinition::invalid('Los parámetros generales deben iniciar en una fecha futura.');
   }
  }
  return $periods;
 }
 private function dates(int $org,object $p,string $from,?string $until):void {
  $today=Time::now($p->calendar_timezone)->toDateString();
  if($p->status!=='confirmed'||$from<$today||$from<$p->starts_on||($p->ends_on&&(!$until||$until>Time::parse($p->ends_on)->addDay()->toDateString())))ScheduleDefinition::invalid('La vigencia debe ser prospectiva y estar dentro de la relación laboral.');
  if($from===$today){$correctedOpen=app(\App\Attendance\Incidents\EffectiveAttendance::class)->latest($org,$p->id)?app(\App\Attendance\Incidents\EffectiveAttendance::class)->state($org,$p)['name']!=='idle':false;abort_if($correctedOpen,409,'Existe una jornada efectiva abierta. Programa el cambio para mañana.');$open=DB::table('labor_attendance_streams')->where('organization_id',$org)->where('employment_id',$p->id)->whereNotNull('open_command_id')->exists();$start=Time::parse($today,$p->calendar_timezone)->utc();$entry=DB::table('labor_attendance_commands')->where('organization_id',$org)->where('employment_id',$p->id)->where('kind','entry')->where('result','applied')->where('received_at','>=',$start)->exists();abort_if($open||$entry,409,'Hoy ya tiene marcajes o una jornada abierta. Programa el cambio para mañana.');}
 }
 public function execute(User $u,int $org,array $d,string $preview):array {
  return DB::transaction(function()use($u,$org,$d,$preview){
   DB::table('organizations')->where('id',$org)->lock(DB::getDriverName()==='pgsql'?'FOR NO KEY UPDATE':true)->first();
   $hash=$this->hash($d);
   Validator::make($d,['command_id'=>'required|uuid'])->validate();
   $prior=DB::table('labor_schedule_changes')->where('organization_id',$org)->where('actor_user_id',$u->id)->where('command_id',strtolower($d['command_id']))->first();
   $periods=$this->check($u,$org,$d,$prior!==null);
   if($prior){abort_unless(hash_equals($prior->payload_hash,$hash),409,'El mismo comando contiene otro cambio.');return json_decode($prior->result_json,true,flags:JSON_THROW_ON_ERROR);}
   try{$seal=json_decode(Crypt::decryptString($preview),true,flags:JSON_THROW_ON_ERROR);}catch(\Throwable){abort(409,'Revisa de nuevo el cambio antes de guardarlo.');}
   abort_unless($seal['org']===$org&&$seal['actor']===$u->id&&$seal['expires']>=now()->timestamp&&hash_equals($seal['hash'],$hash)&&hash_equals($seal['revision'],$this->revision($org)),409,'La revisión venció o hay cambios posteriores. Revisa nuevamente.');
   $change=DB::table('labor_schedule_changes')->insertGetId(['organization_id'=>$org,'actor_user_id'=>$u->id,'command_id'=>strtolower($d['command_id']),'payload_hash'=>$hash,'action'=>$d['action'],'created_at'=>now()]);
   if(in_array($d['action'],['save','draft','archive','policy']))\App\Attendance\Security\Authorization::recordCapability($u,$org,$d['action']==='policy'?'schedules.policy':'schedules.manage','schedule.change',$change,uuid:$d['command_id']);
   foreach($periods as $period)\App\Attendance\Security\Authorization::recordCapability($u,$org,'schedules.assign','schedule.change',$change,$period,uuid:$d['command_id']);
   $result=['action'=>$d['action'],'assigned'=>0];$version=null;$template=null;
   if(in_array($d['action'],['save','draft','archive'])){
    if(isset($d['template_id'])){$template=LaborControl::row('labor_schedule_templates',$org,(int)$d['template_id']);DB::table('labor_schedule_templates')->where('id',$template->id)->where('organization_id',$org)->update(['revision'=>$template->revision+1,'updated_by'=>$u->id,'updated_at'=>now()]);$tid=$template->id;}
    else {Validator::make($d,['name'=>'required|string|max:160'])->validate();$tid=DB::table('labor_schedule_templates')->insertGetId(['organization_id'=>$org,'name'=>$d['name'],'revision'=>1,'created_by'=>$u->id,'updated_by'=>$u->id,'created_at'=>now(),'updated_at'=>now()]);}
    $result['template_id']=$tid;
    if($d['action']==='archive')DB::table('labor_schedule_templates')->where('id',$tid)->update(['archived_at'=>now()]);
    else {$def=ScheduleDefinition::normalize($d['definition']);Validator::make($d,['name'=>'required|string|max:160'])->validate();DB::table('labor_schedule_templates')->where('id',$tid)->update(['name'=>$d['name'],'draft_json'=>$d['action']==='draft'?ScheduleDefinition::json($def):null]);if($d['action']==='save')$version=$this->version($org,$u,$change,$def,$tid);}
   }
   if($d['action']==='assign')$version=(int)$d['version_id'];
   if($d['action']==='exception'){$result['version_ids']=$this->exception($org,$u,$periods[0],$change,$d);$result['assigned']=1;$this->boundaries($org,$periods[0]);}
   if($version!==null||$d['action']==='cancel')foreach($periods as $p){$layer=in_array($d['action'],['exception','cancel'])?'exception':'base';$this->replace($org,$p,$layer,$version,$d['valid_from'],$d['valid_until']??null,$change,$d['reason']);$this->boundaries($org,$p);$result['assigned']++;}
   if($version)$result['version_id']=$version;
   if($d['action']==='policy'){
    Validator::make($d,['entry_tolerance'=>'nullable|integer|min:0|max:1440','exit_tolerance'=>'nullable|integer|min:0|max:1440'])->validate();
    DB::table('labor_schedule_policy_versions')->where('organization_id',$org)->where('effective_from',$d['valid_from'])->whereNull('superseded_at')->update(['superseded_at'=>now(),'superseded_by_change'=>$change]);
    DB::table('labor_schedule_policy_versions')->insert(['organization_id'=>$org,'effective_from'=>$d['valid_from'],'entry_tolerance'=>$d['entry_tolerance']??null,'exit_tolerance'=>$d['exit_tolerance']??null,'revision'=>1+(int)DB::table('labor_schedule_policy_versions')->where('organization_id',$org)->max('revision'),'created_by'=>$u->id,'change_id'=>$change,'reason'=>$d['reason'],'created_at'=>now()]);
   }
   DB::table('labor_schedule_changes')->where('id',$change)->update(['result_json'=>ScheduleDefinition::json($result)]);return $result;
  },3);
 }
 private function version(int $org,User $u,int $change,array $definition,?int $template,?int $employment=null,?int $source=null):int {
  $days=$definition['days'];unset($definition['days']);
  $n=1+(int)DB::table('labor_schedule_versions')->where('organization_id',$org)->when($template,fn($q)=>$q->where('template_id',$template),fn($q)=>$q->where('employment_id',$employment))->max('version');
  $id=DB::table('labor_schedule_versions')->insertGetId($definition+['organization_id'=>$org,'kind'=>$template?'template':'exception','template_id'=>$template,'employment_id'=>$employment,'source_version_id'=>$source,'version'=>$n,'content_hash'=>$this->hash($definition+['days'=>$days]),'created_by'=>$u->id,'change_id'=>$change,'created_at'=>now()]);
  foreach($days as $day)DB::table('labor_schedule_days')->insert($day+['organization_id'=>$org,'version_id'=>$id]);
  DB::table('labor_schedule_versions')->where('id',$id)->update(['sealed_at'=>now()]);return $id;
 }
 private function replace(int $org,object $p,string $layer,?int $version,string $from,?string $until,int $change,string $reason):void {
  if($version){$v=LaborControl::row('labor_schedule_versions',$org,$version);if($v->calendar_timezone!==$p->calendar_timezone)ScheduleDefinition::invalid('La zona del horario debe coincidir con la relación laboral.');}
  $q=DB::table('labor_schedule_assignments')->where('organization_id',$org)->where('employment_id',$p->id)->where('layer',$layer)->whereNull('superseded_at')->where(fn($q)=>$q->whereNull('valid_until')->orWhere('valid_until','>',$from));if($until)$q->where('valid_from','<',$until);
  $old=$q->lockForUpdate()->get();
  foreach($old as $a){DB::table('labor_schedule_assignments')->where('id',$a->id)->update(['superseded_at'=>now(),'superseded_by_change'=>$change]);if($a->valid_from<$from)$this->segment($org,$p,$layer,$a->version_id,$a->valid_from,$from,$change,$reason);if($until&&(!$a->valid_until||$a->valid_until>$until))$this->segment($org,$p,$layer,$a->version_id,$until,$a->valid_until,$change,$reason);}
  if($version)$this->segment($org,$p,$layer,$version,$from,$until,$change,$reason);
 }
 private function definition(int $org,int $version):array {
  $v=LaborControl::row('labor_schedule_versions',$org,$version);
  $def=array_intersect_key((array)$v,array_flip(['calendar_timezone','tolerance_mode','entry_tolerance','exit_tolerance','expected_breaks','warning_minutes']));
  $def['days']=DB::table('labor_schedule_days')->where('organization_id',$org)->where('version_id',$version)->orderBy('weekday')->get()->map(fn($d)=>array_diff_key((array)$d,array_flip(['id','organization_id','version_id'])))->all();return ScheduleDefinition::normalize($def);
 }
 private function exception(int $org,User $u,object $p,int $change,array $d):array {
  $from=$d['valid_from'];$until=$d['valid_until']??null;
  $q=DB::table('labor_schedule_assignments')->where('organization_id',$org)->where('employment_id',$p->id)->where('layer','base')->whereNull('superseded_at')->where(fn($q)=>$q->whereNull('valid_until')->orWhere('valid_until','>',$from));if($until)$q->where('valid_from','<',$until);$rows=$q->orderBy('valid_from')->get();
  if($rows->isEmpty()||$rows->first()->valid_from>$from)ScheduleDefinition::invalid('Asigna primero un horario habitual para este periodo.');
  $source=$this->definition($org,$rows->first()->version_id);$requested=ScheduleDefinition::normalize($d['definition']);
  if(isset($d['source_version_id']))abort_unless((int)$d['source_version_id']===(int)$rows->first()->version_id,409,'Cambió el horario habitual. Prepara otra vez la excepción.');
  $cursor=$from;$ids=[];
  foreach($rows as $a){if($cursor===null)break;if($a->valid_from>$cursor)ScheduleDefinition::invalid('La excepción tiene un tramo sin horario habitual.');$end=$until;if($a->valid_until&&(!$end||$a->valid_until<$end))$end=$a->valid_until;
   $def=$this->definition($org,$a->version_id);
   foreach($requested as $field=>$value){if($field==='days'){foreach($value as $i=>$day)foreach($day as $key=>$v)if($v!==$source['days'][$i][$key])$def['days'][$i][$key]=$v;}elseif($value!==$source[$field])$def[$field]=$value;}
   $def=ScheduleDefinition::normalize($def);$id=$this->version($org,$u,$change,$def,null,$p->id,$a->version_id);$this->replace($org,$p,'exception',$id,$cursor,$end,$change,$d['reason']);$ids[]=$id;$cursor=$end;if($cursor===$until)break;
  }
  if($cursor!==$until)ScheduleDefinition::invalid('La excepción excede la vigencia del horario habitual.');return $ids;
 }
 private function boundaries(int $org,object $p):void {
  $bounds=DB::table('labor_schedule_assignments')->where('organization_id',$org)->where('employment_id',$p->id)->whereNull('superseded_at')->get(['valid_from','valid_until'])->flatMap(fn($a)=>[$a->valid_from,$a->valid_until])->filter()->unique();
  $projection=app(ScheduleProjection::class);
  foreach($bounds as $date){$days=[];foreach([Time::parse($date)->subDay()->toDateString(),$date] as $day){$a=$projection->effective($org,$p->id,$day);$days[]=$a?DB::table('labor_schedule_days')->where('organization_id',$org)->where('version_id',$a->version_id)->where('weekday',Time::parse($day)->isoWeekday())->first():null;}
   [$a,$b]=$days;if($a?->working_day&&$b?->working_day&&$a->end_minute+1440*$a->end_offset>1440+$b->start_minute)ScheduleDefinition::invalid('El cambio se solapa con el turno previsto del día anterior. Elige otra vigencia u horario.');
  }
 }
 private function segment(int $org,object $p,string $layer,int $version,string $from,?string $until,int $change,string $reason):void {
  DB::table('labor_schedule_assignments')->insert(['organization_id'=>$org,'employee_id'=>$p->employee_id,'employment_id'=>$p->id,'layer'=>$layer,'version_id'=>$version,'valid_from'=>$from,'valid_until'=>$until,'change_id'=>$change,'reason'=>$reason,'created_at'=>now()]);
 }
}
