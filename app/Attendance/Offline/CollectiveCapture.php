<?php
namespace App\Attendance\Offline;
use App\Attendance\{LaborControl,LaborAttendance};
use App\Attendance\Incidents\AdjustedJourney;
use App\Attendance\Schedules\ScheduleDefinition;
use App\Models\User;
use Illuminate\Support\Facades\{DB,Validator};
use Carbon\CarbonImmutable as Time;
final class CollectiveCapture {
 public function execute(User $u,int $org,int $terminal,array $data):array {
  LaborControl::enabled($org,'collective_enabled');$d=Validator::make($data,['batch_uuid'=>'required|uuid','kind'=>'required|in:entry,break_start,break_end,exit','reason'=>'required|string|min:8|max:240','items'=>'required|array|min:1|max:50','items.*.employment_id'=>'required|integer|distinct','items.*.command_uuid'=>'required|uuid|distinct'])->validate();
  $d['batch_uuid']=strtolower($d['batch_uuid']);foreach($d['items'] as &$i){$i=['employment_id'=>(int)$i['employment_id'],'command_uuid'=>strtolower($i['command_uuid'])];}unset($i);usort($d['items'],fn($a,$b)=>$a['employment_id']<=>$b['employment_id']);$digest=AdjustedJourney::hash($d);
  $batch=DB::transaction(function()use($u,$org,$terminal,$d,$digest){app(OfflineAuthorization::class)->terminal($u,$org,$terminal);$old=DB::table('labor_capture_batches')->where('organization_id',$org)->where('batch_uuid',$d['batch_uuid'])->first();if($old){abort_unless($old->actor_user_id===$u->id&&$old->terminal_id===$terminal&&hash_equals($old->payload_digest,$digest),409,'El lote ya existe con otro contenido.');return $old;}
   $id=DB::table('labor_capture_batches')->insertGetId(['organization_id'=>$org,'terminal_id'=>$terminal,'actor_user_id'=>$u->id,'batch_uuid'=>$d['batch_uuid'],'payload_digest'=>$digest,'payload_json'=>ScheduleDefinition::json($d),'captured_at'=>Time::now('UTC'),'created_at'=>now()]);return LaborControl::row('labor_capture_batches',$org,$id);
  },3);
  $out=[];foreach($d['items'] as $item){$out[]=DB::transaction(function()use($u,$org,$batch,$item){LaborControl::row('labor_capture_batches',$org,$batch->id);$digest=AdjustedJourney::hash([$batch->batch_uuid,$item]);$old=DB::table('labor_capture_batch_results')->where('organization_id',$org)->where('command_uuid',$item['command_uuid'])->first();if($old){if($old->batch_id!==$batch->id||!hash_equals($old->payload_digest,$digest))return ['command_uuid'=>$item['command_uuid'],'employment_id'=>$item['employment_id'],'status'=>'conflict','reason'=>'Comando utilizado por otro lote; se conservó su original.'];return json_decode($old->receipt_json,true);}
   try{$command=DB::transaction(fn()=>app(LaborAttendance::class)->collectiveMark($u,$org,$batch,$item));$result=['command_uuid'=>$item['command_uuid'],'employment_id'=>$item['employment_id'],'status'=>$command->result,'receipt'=>json_decode($command->receipt_json,true),'batch_uuid'=>$batch->batch_uuid];}
   catch(\Symfony\Component\HttpKernel\Exception\HttpException $e){if(!in_array($e->getStatusCode(),[403,404,409,422,429]))throw $e;$result=['command_uuid'=>$item['command_uuid'],'employment_id'=>$item['employment_id'],'status'=>'rejected','reason'=>'No autorizado o cambió el contexto; conserva este resultado individual.','http_status'=>$e->getStatusCode(),'batch_uuid'=>$batch->batch_uuid];}
   DB::table('labor_capture_batch_results')->insert(['organization_id'=>$org,'batch_id'=>$batch->id,'command_uuid'=>$item['command_uuid'],'payload_digest'=>$digest,'employment_id'=>$item['employment_id'],'status'=>$result['status'],'receipt_json'=>ScheduleDefinition::json($result),'created_at'=>now()]);return $result;
  },3);}return ['batch_uuid'=>$batch->batch_uuid,'captured_at'=>Time::parse($batch->captured_at,'UTC')->toIso8601String(),'items'=>$out];
 }
}
