<?php
namespace App\Attendance\Journeys;
use App\Attendance\{LaborControl};
use App\Attendance\Schedules\ScheduleDefinition;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Carbon\CarbonImmutable as Time;
final class JourneyCalculator {
 public function calculate(User $actor,int $org,int $employment):array {
  LaborControl::enabled($org,'journeys_enabled');
  return DB::transaction(function()use($actor,$org,$employment){
   // Same employment lock as marking: one coherent history, including pending declarations.
   $p=LaborControl::row('employments',$org,$employment);JourneyAccess::require($actor,$org,'journeys.calculate',$p);
   if(\Illuminate\Support\Facades\Schema::hasTable('labor_adjustment_decisions')&&DB::table('labor_adjustment_decisions')->where('organization_id',$org)->where('employment_id',$employment)->where('decision','admitted')->exists())return app(\App\Attendance\Incidents\AdjustedJourney::class)->calculate($actor,$org,$p);
   $definition=ScheduleDefinition::json(JourneyAlgorithm::POLICY);$pd=hash('sha256',JourneyAlgorithm::VERSION.':'.$definition);
   // Distinct employments may initialize the same immutable organization policy concurrently.
   DB::table('labor_calculation_policy_versions')->insertOrIgnore(['organization_id'=>$org,'algorithm'=>JourneyAlgorithm::VERSION,'definition_json'=>$definition,'digest'=>$pd,'created_by'=>$actor->id,'created_at'=>now()]);
   $policy=DB::table('labor_calculation_policy_versions')->where('organization_id',$org)->where('digest',$pd)->first();
   $facts=$this->facts($org,$employment);$projection=app(JourneyAlgorithm::class)->project($facts);$ids=[];
   foreach($projection as $key=>$item){
    $input=['contract'=>1,'algorithm'=>JourneyAlgorithm::VERSION,'policy_digest'=>$pd,'policy'=>JourneyAlgorithm::POLICY,'organization_id'=>$org,'employer_entity_id'=>(int)$p->employer_entity_id,'employment_id'=>$employment,'subject_key'=>$key,'context'=>$item['context'],'facts'=>$item['facts'],'admitted_adjustments'=>[],'agreements'=>[]];
    $json=ScheduleDefinition::json($input);$digest=hash('sha256',$json);$query=DB::table('labor_journey_result_versions')->where('organization_id',$org)->where('employment_id',$employment)->where('subject_key',$key);
    $prior=(clone $query)->where('input_digest',$digest)->whereNotNull('sealed_at')->first();if($prior){$ids[$key]=$prior->id;continue;}
    $out=ScheduleDefinition::json($item['output']);$scope=['organization_id'=>$org,'employee_id'=>$p->employee_id,'employment_id'=>$employment];
    $id=DB::table('labor_journey_result_versions')->insertGetId($scope+['employer_entity_id'=>$p->employer_entity_id,'subject_key'=>$key,'kind'=>$item['kind'],'operational_date'=>$item['context']['operational_date'],'calendar_timezone'=>$item['context']['timezone'],'version'=>((int)(clone $query)->max('version'))+1,'policy_id'=>$policy->id,'algorithm'=>JourneyAlgorithm::VERSION,'input_digest'=>$digest,'output_digest'=>hash('sha256',$out),'input_json'=>$json,'output_json'=>$out,'status'=>$item['output']['status'],'input_count'=>count($item['facts']),'finding_count'=>count($item['output']['findings']),'created_by'=>$actor->id,'created_at'=>now()]);
    foreach($item['facts'] as $f)DB::table('labor_journey_result_inputs')->insert($scope+['result_id'=>$id,'command_id'=>$f['id'],'input_digest'=>hash('sha256',ScheduleDefinition::json($f)),'disposition'=>$f['result']]);
    foreach($item['output']['findings'] as $i=>$f)DB::table('labor_journey_findings')->insert($scope+['result_id'=>$id,'ordinal'=>$i,'code'=>$f['code'],'detail_json'=>ScheduleDefinition::json($f)]);
    DB::table('labor_journey_result_versions')->where('id',$id)->update(['sealed_at'=>now()]);
    \App\Attendance\Security\Authorization::recordCapability($actor,$org,'journeys.calculate','journey.calculate',$id,$p);LaborControl::audit($org,$actor->id,'journey.calculated',$id,['input_digest'=>$digest,'algorithm'=>JourneyAlgorithm::VERSION]);$ids[$key]=$id;
   }
   return $ids;
  },3);
 }
 public function facts(int $org,int $employment):array {
  $contexts=DB::table('labor_attendance_schedule_contexts')->where('organization_id',$org)->where('employment_id',$employment)->get()->keyBy('entry_id');
  $commands=DB::table('labor_attendance_commands')->where('organization_id',$org)->where('employment_id',$employment)->orderBy('id')->get();$ids=$commands->pluck('id');
  $geo=DB::table('labor_geo_evidence')->where('organization_id',$org)->whereIn('command_id',$ids)->get()->keyBy('command_id');
  $captures=DB::table('labor_terminal_captures')->where('organization_id',$org)->whereIn('command_id',$ids)->get()->keyBy('command_id');
  return $commands->map(function($c)use($contexts,$geo,$captures){$ctx=$contexts[$c->id]??null;
   return ['id'=>(int)$c->id,'uuid'=>$c->command_id,'payload_hash'=>$c->payload_hash,'kind'=>$c->kind,'result'=>$c->result,'reason'=>$c->reason,'received_at'=>Time::parse($c->received_at,'UTC')->toIso8601String(),'declared_at'=>$c->declared_at,'receipt'=>json_decode($c->receipt_json,true,flags:JSON_THROW_ON_ERROR),'receipt_hash'=>hash('sha256',$c->receipt_json),'user_id'=>$c->user_id,'capture_method'=>$c->capture_method,'geo'=>isset($geo[$c->id])?(array)$geo[$c->id]:null,'capture'=>isset($captures[$c->id])?(array)$captures[$c->id]:null,'schedule'=>$ctx?['id'=>$ctx->id,'algorithm'=>$ctx->algorithm_version,'digest'=>$ctx->snapshot_hash,'snapshot'=>json_decode($ctx->snapshot_json,true,flags:JSON_THROW_ON_ERROR)]:null];
  })->all();
 }
 public function reproduce(object $result):bool {
  if($result->algorithm===\App\Attendance\Offline\OfflineJourney::VERSION)return app(\App\Attendance\Offline\OfflineJourney::class)->reproduce($result);
  if($result->algorithm===\App\Attendance\Incidents\AdjustedJourney::VERSION)return app(\App\Attendance\Incidents\AdjustedJourney::class)->reproduce($result);
  $in=json_decode($result->input_json,true,flags:JSON_THROW_ON_ERROR);
  if($in['algorithm']!==JourneyAlgorithm::VERSION||$in['policy']!==JourneyAlgorithm::POLICY||!hash_equals($in['policy_digest'],hash('sha256',JourneyAlgorithm::VERSION.':'.ScheduleDefinition::json(JourneyAlgorithm::POLICY)))||!hash_equals($result->output_digest,hash('sha256',$result->output_json)))return false;
  $projection=app(JourneyAlgorithm::class)->project($in['facts']);$out=$projection[$in['subject_key']]['output']??null;
  return hash_equals($result->input_digest,hash('sha256',ScheduleDefinition::json($in)))&&$out!==null&&hash_equals($result->output_digest,hash('sha256',ScheduleDefinition::json($out)));
 }
}
