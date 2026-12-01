<?php
namespace App\Attendance\Offline;
use App\Attendance\{LaborControl};
use App\Attendance\Journeys\JourneyCalculator;
use App\Attendance\Incidents\AdjustedJourney;
use App\Attendance\Schedules\ScheduleDefinition;
use Illuminate\Support\Facades\DB;
final class OfflineJourney {
 public const VERSION='journey-offline-v3';
 public const POLICY=['base'=>'journey-511-v2','offline'=>'explicit_admission_declared_time','receipt'=>'separate_server_time','unit'=>'seconds','recognition'=>'not_implemented'];
 public static function hash(mixed $v):string{return AdjustedJourney::hash($v);}
 public static function interpreter(array $adjustments):object {foreach($adjustments as $a)foreach($a['events'] as $e)if(isset($e['offline_source']))return app(self::class);return app(AdjustedJourney::class);}
 public function admitted(int $org,int $employment):array{return app(AdjustedJourney::class)->admitted($org,$employment);}
 public function state(array $facts,bool $strict=true):array{return app(AdjustedJourney::class)->state($facts,$strict);}
 public function effective(array $facts,array $adjustments):array {
  $out=app(AdjustedJourney::class)->effective($facts,$adjustments);$sources=[];foreach($adjustments as $a)foreach($a['events'] as $i=>$e)if(isset($e['offline_source']))$sources[-($a['proposal_id']*16+$i+1)]=$e['offline_source'];
  foreach($out as &$f)if(isset($sources[$f['id']])){$f['offline_source']=$sources[$f['id']];$f['capture_method']='offline_assisted';$f['user_id']=$f['offline_source']['actor_user_id'];$f['receipt']['authorship']='Declaración offline del residente, incorporada por resolución. No es marcaje online ni conformidad del trabajador.';}unset($f);return $out;
 }
 public function project(array $facts,array $adjustments):array {
  $out=app(AdjustedJourney::class)->project($facts,$adjustments);$effective=collect($this->effective($facts,$adjustments))->keyBy('id');
  foreach($out as &$item){$item['output']['interpretation']=self::VERSION;foreach($item['output']['timeline']??[] as $i=>$row){$f=$effective[$row['id']];if(isset($f['offline_source'])){$item['output']['timeline'][$i]=array_replace($row,['provenance'=>'offline_admitted','method'=>'offline_assisted','actor_id'=>$f['user_id'],'authorship'=>$f['receipt']['authorship'],'original_received_at'=>$f['offline_source']['received_at'],'declared_at'=>$f['offline_source']['declared_at'],'offline_source'=>$f['offline_source']['id']]);}}}unset($item);return $out;
 }
 public function calculate(object $actor,int $org,object $p):array {
  // Require an enclosing employment-locked transaction and an explicit calculation/resolution capability.
  abort_unless(DB::transactionLevel()>0,409);LaborControl::row('employments',$org,$p->id);
  abort_unless(\App\Attendance\Journeys\JourneyAccess::allows($actor,$org,'journeys.calculate',$p)||\App\Attendance\Incidents\IncidentAccess::allows($actor,$org,'adjustments.resolve',$p),403);
  $facts=app(JourneyCalculator::class)->facts($org,$p->id);$adjustments=$this->admitted($org,$p->id);$projection=$this->project($facts,$adjustments);$ids=[];
  $pd=self::hash(['algorithm'=>self::VERSION,'policy'=>self::POLICY]);
  DB::table('labor_calculation_policy_versions')->insertOrIgnore(['organization_id'=>$org,'algorithm'=>self::VERSION,'definition_json'=>ScheduleDefinition::json(self::POLICY),'digest'=>$pd,'created_by'=>$actor->id,'created_at'=>now()]);$policy=DB::table('labor_calculation_policy_versions')->where('organization_id',$org)->where('digest',$pd)->first();
  foreach($projection as $key=>$item){
   $input=['contract'=>3,'algorithm'=>self::VERSION,'policy'=>self::POLICY,'policy_digest'=>$pd,'organization_id'=>$org,'employer_entity_id'=>$p->employer_entity_id,'employment_id'=>$p->id,'subject_key'=>$key,'context'=>$item['context'],'facts'=>$facts,'admitted_adjustments'=>$adjustments,'agreements'=>[]];$json=ScheduleDefinition::json($input);$digest=hash('sha256',$json);$q=DB::table('labor_journey_result_versions')->where('organization_id',$org)->where('employment_id',$p->id)->where('subject_key',$key);$prior=(clone $q)->where('input_digest',$digest)->whereNotNull('sealed_at')->first();if($prior){$ids[$key]=$prior->id;continue;}
   $out=ScheduleDefinition::json($item['output']);$scope=['organization_id'=>$org,'employee_id'=>$p->employee_id,'employment_id'=>$p->id];
   $id=DB::table('labor_journey_result_versions')->insertGetId($scope+['employer_entity_id'=>$p->employer_entity_id,'subject_key'=>$key,'kind'=>$item['kind'],'operational_date'=>$item['context']['operational_date'],'calendar_timezone'=>$item['context']['timezone'],'version'=>(int)(clone $q)->max('version')+1,'policy_id'=>$policy->id,'algorithm'=>self::VERSION,'input_digest'=>$digest,'output_digest'=>hash('sha256',$out),'input_json'=>$json,'output_json'=>$out,'status'=>$item['output']['status'],'input_count'=>count($facts),'finding_count'=>count($item['output']['findings']),'created_by'=>$actor->id,'created_at'=>now()]);
   foreach($facts as $f)DB::table('labor_journey_result_inputs')->insert($scope+['result_id'=>$id,'command_id'=>$f['id'],'input_digest'=>self::hash($f),'disposition'=>$f['result']]);
   foreach($item['output']['findings'] as $i=>$f)DB::table('labor_journey_findings')->insert($scope+['result_id'=>$id,'ordinal'=>$i,'code'=>$f['code'],'detail_json'=>ScheduleDefinition::json($f)]);
   DB::table('labor_journey_result_versions')->where('id',$id)->update(['sealed_at'=>now()]);LaborControl::audit($org,$actor->id,'journey.adjusted',$id,['algorithm'=>self::VERSION,'input_digest'=>$digest]);$ids[$key]=$id;
  }return $ids;
 }

 public function reproduce(object $row):bool {
  $i=json_decode($row->input_json,true,flags:JSON_THROW_ON_ERROR);if(($i['algorithm']??null)!==self::VERSION||$i['policy']!==self::POLICY||!hash_equals($row->input_digest,self::hash($i))||!hash_equals($row->output_digest,hash('sha256',$row->output_json))||$i['policy_digest']!==self::hash(['algorithm'=>self::VERSION,'policy'=>self::POLICY]))return false;$out=$this->project($i['facts'],$i['admitted_adjustments'])[$i['subject_key']]['output']??null;return $out!==null&&hash_equals($row->output_digest,self::hash($out));
 }
}
