<?php
namespace App\Attendance\Incidents;
use App\Attendance\{LaborControl,LaborAttendanceState};
use App\Attendance\Journeys\{JourneyAlgorithm,JourneyCalculator};
use App\Attendance\Schedules\ScheduleDefinition;
use Illuminate\Support\Facades\DB;
use Carbon\CarbonImmutable as Time;
/** Separate interpretation. JourneyAlgorithm v1 remains byte-for-byte unchanged. */
final class AdjustedJourney {
 public const VERSION='journey-511-v2';
 public const POLICY=['base'=>'journey-510-v1','overlay'=>'explicit_admission_only','ordering'=>'effective_utc_then_original_sequence','unit'=>'seconds','recognition'=>'not_implemented'];
 public static function hash(mixed $v):string {return hash('sha256',ScheduleDefinition::json($v));}
 public function admitted(int $org,int $employment):array {
  return DB::table('labor_adjustment_decisions')->where('organization_id',$org)->where('employment_id',$employment)->where('decision','admitted')->orderBy('id')->get()->map(fn($d)=>['id'=>$d->id,'proposal_id'=>$d->proposal_id,'actor'=>$d->created_by,'decided_at'=>$d->created_at,'reason'=>$d->reason,'events'=>json_decode($d->overlay_json,true,flags:JSON_THROW_ON_ERROR)])->all();
 }
 public function effective(array $facts,array $adjustments):array {
  $map=[];$previous=null;
  foreach($facts as $f){if($f['result']==='applied'){$at=JourneyAlgorithm::instant($f['received_at']);$f['clock_conflict']=$previous!==null&&$at<$previous;$previous=$at;}$map[$f['id']]=$f;}
  foreach($adjustments as $a)foreach($a['events'] as $i=>$event){
   if($event['source_id']){$f=$map[$event['source_id']]??null;abort_unless($f&&$f['result']==='pending_review',409,'La declaración ya fue admitida o dejó de estar disponible.');$f['original_result']=$f['result'];$f['result']='applied';$f['schedule']=$event['schedule']??$f['schedule'];}
   else {$id=-($a['proposal_id']*16+$i+1);$f=['id'=>$id,'uuid'=>'adjustment:'.$a['proposal_id'].':'.$i,'kind'=>$event['kind'],'result'=>'applied','reason'=>'admitted_adjustment','received_at'=>$event['at'],'declared_at'=>$event['at'],'payload_hash'=>self::hash($event),'receipt_hash'=>null,'receipt'=>['center'=>$event['center_name'],'point'=>'Regularización motivada','timezone'=>$event['timezone'],'authorship'=>'Ajuste admitido por responsable. No es un marcaje ni conformidad del trabajador.'],'user_id'=>$a['actor'],'capture_method'=>'adjustment','geo'=>null,'capture'=>null,'schedule'=>$event['schedule']??null];}
   $f['adjustment_ref']=$a['id'];$f['adjustment_proposal']=$a['proposal_id'];$f['original_received_at']=$f['received_at'];$f['received_at']=$event['at'];$f['receipt']['authorship']='Ajuste admitido por responsable. Original y declaración conservados; sin conformidad bilateral.';$map[$f['id']]=$f;
  }
  $all=array_values($map);usort($all,fn($a,$b)=>JourneyAlgorithm::instant($a['received_at'])<=>JourneyAlgorithm::instant($b['received_at'])?:($a['id']<0&&$b['id']<0?($b['id']<=>$a['id']):($a['id']<=>$b['id'])));return $all;
 }
 public function state(array $effective,bool $strict=true):array {
  $state='idle';$entry=null;$break=null;$lastAt=null;
  foreach($effective as $f){if($f['result']!=='applied')continue;
   $currentAt=JourneyAlgorithm::instant($f['received_at']);if($strict)abort_if(($lastAt!==null&&$currentAt<$lastAt)||($f['clock_conflict']??false)||LaborAttendanceState::incompatibility($state,$f['kind'])!==null,409,'La secuencia propuesta conserva conflictos. Revisa los hechos antes de admitirla.');
   $lastAt=$currentAt;
   if($f['kind']==='entry'){$state='open';$entry=$f;$break=null;}
   if($f['kind']==='break_start'){$state='break';$break=$f;}
   if($f['kind']==='break_end'){$state='open';$break=null;}
   if($f['kind']==='exit'){$state='idle';$entry=null;$break=null;}
  }
  return ['name'=>$state,'entry'=>$entry,'break'=>$break,'last_at'=>$lastAt];
 }
 public function project(array $facts,array $adjustments):array {
  $effective=$this->effective($facts,$adjustments);$projection=app(JourneyAlgorithm::class)->project($effective);
  foreach($projection as &$item){$item['output']['adjustment_refs']=array_column($adjustments,'id');$item['output']['interpretation']=self::VERSION;
   if(isset($item['output']['timeline']))foreach($item['output']['timeline'] as &$row){$f=collect($effective)->firstWhere('id',$row['id']);$row['provenance']=isset($f['adjustment_ref'])?'admitted_adjustment':'original';$row['adjustment_ref']=$f['adjustment_ref']??null;$row['original_result']=$f['original_result']??$f['result'];}unset($row);
  }unset($item);return $projection;
 }
 public function calculate(object $actor,int $org,object $p):array {
  $interpreter=\App\Attendance\Offline\OfflineJourney::interpreter($this->admitted($org,$p->id));if($interpreter instanceof \App\Attendance\Offline\OfflineJourney)return $interpreter->calculate($actor,$org,$p);
  // Require an enclosing employment-locked transaction and an explicit calculation/resolution capability.
  abort_unless(DB::transactionLevel()>0,409);LaborControl::row('employments',$org,$p->id);
  abort_unless(\App\Attendance\Journeys\JourneyAccess::allows($actor,$org,'journeys.calculate',$p)||IncidentAccess::allows($actor,$org,'adjustments.resolve',$p),403);
  $facts=app(JourneyCalculator::class)->facts($org,$p->id);$adjustments=$this->admitted($org,$p->id);$projection=$this->project($facts,$adjustments);$ids=[];
  $pd=self::hash(['algorithm'=>self::VERSION,'policy'=>self::POLICY]);
  DB::table('labor_calculation_policy_versions')->insertOrIgnore(['organization_id'=>$org,'algorithm'=>self::VERSION,'definition_json'=>ScheduleDefinition::json(self::POLICY),'digest'=>$pd,'created_by'=>$actor->id,'created_at'=>now()]);$policy=DB::table('labor_calculation_policy_versions')->where('organization_id',$org)->where('digest',$pd)->first();
  foreach($projection as $key=>$item){
   $input=['contract'=>2,'algorithm'=>self::VERSION,'policy'=>self::POLICY,'policy_digest'=>$pd,'organization_id'=>$org,'employer_entity_id'=>$p->employer_entity_id,'employment_id'=>$p->id,'subject_key'=>$key,'context'=>$item['context'],'facts'=>$facts,'admitted_adjustments'=>$adjustments,'agreements'=>[]];$json=ScheduleDefinition::json($input);$digest=hash('sha256',$json);$q=DB::table('labor_journey_result_versions')->where('organization_id',$org)->where('employment_id',$p->id)->where('subject_key',$key);$prior=(clone $q)->where('input_digest',$digest)->whereNotNull('sealed_at')->first();if($prior){$ids[$key]=$prior->id;continue;}
   $out=ScheduleDefinition::json($item['output']);$scope=['organization_id'=>$org,'employee_id'=>$p->employee_id,'employment_id'=>$p->id];
   $id=DB::table('labor_journey_result_versions')->insertGetId($scope+['employer_entity_id'=>$p->employer_entity_id,'subject_key'=>$key,'kind'=>$item['kind'],'operational_date'=>$item['context']['operational_date'],'calendar_timezone'=>$item['context']['timezone'],'version'=>(int)(clone $q)->max('version')+1,'policy_id'=>$policy->id,'algorithm'=>self::VERSION,'input_digest'=>$digest,'output_digest'=>hash('sha256',$out),'input_json'=>$json,'output_json'=>$out,'status'=>$item['output']['status'],'input_count'=>count($facts),'finding_count'=>count($item['output']['findings']),'created_by'=>$actor->id,'created_at'=>now()]);
   foreach($facts as $f)DB::table('labor_journey_result_inputs')->insert($scope+['result_id'=>$id,'command_id'=>$f['id'],'input_digest'=>self::hash($f),'disposition'=>$f['result']]);
   foreach($item['output']['findings'] as $i=>$f)DB::table('labor_journey_findings')->insert($scope+['result_id'=>$id,'ordinal'=>$i,'code'=>$f['code'],'detail_json'=>ScheduleDefinition::json($f)]);
   DB::table('labor_journey_result_versions')->where('id',$id)->update(['sealed_at'=>now()]);LaborControl::audit($org,$actor->id,'journey.adjusted',$id,['algorithm'=>self::VERSION,'input_digest'=>$digest]);$ids[$key]=$id;
  }return $ids;
 }
 public function reproduce(object $row):bool {
  $i=json_decode($row->input_json,true,flags:JSON_THROW_ON_ERROR);if(($i['algorithm']??null)!==self::VERSION||$i['policy']!==self::POLICY||!hash_equals($row->input_digest,self::hash($i))||!hash_equals($row->output_digest,hash('sha256',$row->output_json))||$i['policy_digest']!==self::hash(['algorithm'=>self::VERSION,'policy'=>self::POLICY]))return false;
  $out=$this->project($i['facts'],$i['admitted_adjustments'])[$i['subject_key']]['output']??null;return $out!==null&&hash_equals($row->output_digest,self::hash($out));
 }
}
