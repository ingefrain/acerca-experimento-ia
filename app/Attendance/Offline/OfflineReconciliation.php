<?php
namespace App\Attendance\Offline;
use App\Attendance\{LaborControl};
use App\Attendance\Incidents\{IncidentService,IncidentAccess};
use App\Models\User;
use Illuminate\Support\Facades\{DB,Validator};
use Illuminate\Support\Str;
use Carbon\CarbonImmutable as Time;
final class OfflineReconciliation {
 public function prepare(User $u,int $org,array $data):array {
  LaborControl::enabled($org,'offline_enabled');$d=Validator::make($data,['review_uuid'=>'required|uuid','declaration_ids'=>'required|array|min:1|max:50','declaration_ids.*'=>'integer|distinct','reason'=>'required|string|min:8|max:240'])->validate();$rows=DB::table('labor_offline_declarations')->where('organization_id',$org)->whereIn('id',$d['declaration_ids'])->orderBy('declared_at')->orderBy('local_sequence')->get();abort_unless($rows->count()===count($d['declaration_ids']),404);abort_if($rows->groupBy('employment_id')->count()>10,422,'Revisa hasta diez relaciones por conjunto.');$out=[];
  foreach($rows->groupBy('employment_id') as $employment=>$group){try{$out[]=DB::transaction(function()use($u,$org,$employment,$group,$d){$p=LaborControl::row('employments',$org,$employment);IncidentAccess::require($u,$org,'adjustments.propose',$p);abort_unless(IncidentAccess::full($u,$org,$p),403);abort_if($group->count()>8,422,'Selecciona hasta ocho declaraciones por relación.');$events=[];$reasons=[];
    foreach($group as $r){$a=LaborControl::row('labor_offline_authorizations',$org,$r->authorization_id);$pack=json_decode($a->package_json,true);$events[]=['kind'=>$r->kind,'at'=>Time::parse($r->declared_at,'UTC')->toIso8601String(),'center_id'=>$pack['center_id'],'offline_id'=>$r->id];$reasons=array_merge($reasons,json_decode($r->review_reasons_json,true));}
    $seed=$d['review_uuid'].':'.$employment.':'.implode(',',$group->pluck('id')->all());$uuid=fn($suffix)=>self::uuid($seed.':'.$suffix);$s=app(IncidentService::class);$case=$s->open($u,$org,$employment,['command_uuid'=>$uuid('case'),'kind'=>'clarification','description'=>'Conjunto de declaraciones offline para revisión expresa. '.$d['reason']]);$proposal=$s->propose($u,$org,$case['case_id'],['command_uuid'=>$uuid('proposal'),'reason'=>$d['reason'],'events'=>$events]);$v=$s->preview($u,$org,$proposal['proposal_id']);return ['can_resolve'=>IncidentAccess::allows($u,$org,'adjustments.resolve',$p)&&!IncidentAccess::own($u,$org,$p),'employment_id'=>$employment,'case_id'=>$case['case_id'],'proposal_id'=>$proposal['proposal_id'],'review_token'=>$v['token'],'conflict'=>$v['conflict'],'review_reasons'=>array_values(array_unique($reasons)),'before'=>$v['before'],'after'=>$v['after'],'declarations'=>$group->map(fn($r)=>['id'=>$r->id,'kind'=>$r->kind,'declared_at'=>$r->declared_at,'received_at'=>$r->received_at])->all()];
   },3);}catch(\Symfony\Component\HttpKernel\Exception\HttpException $e){$out[]=['employment_id'=>$employment,'conflict'=>$e->getMessage(),'status'=>$e->getStatusCode()];}}
  return ['review_uuid'=>$d['review_uuid'],'items'=>$out];
 }
 public function resolve(User $u,int $org,array $data):array {
  LaborControl::enabled($org,'offline_enabled');$d=Validator::make($data,['review_uuid'=>'required|uuid','reason'=>'required|string|min:8|max:240','items'=>'required|array|min:1|max:10','items.*.proposal_id'=>'required|integer|distinct','items.*.review_token'=>'required|string|size:64'])->validate();$out=[];foreach($d['items'] as $item){try{abort_unless(DB::table('labor_offline_proposal_sources')->where('organization_id',$org)->where('proposal_id',$item['proposal_id'])->exists(),404);$out[]=app(IncidentService::class)->decide($u,$org,$item['proposal_id'],['command_uuid'=>self::uuid($d['review_uuid'].':resolve:'.$item['proposal_id']),'review_token'=>$item['review_token'],'decision'=>'admitted','reason'=>$d['reason']])+['status'=>'admitted'];}catch(\Symfony\Component\HttpKernel\Exception\HttpException $e){$out[]=['proposal_id'=>$item['proposal_id'],'status'=>'conflict','reason'=>$e->getMessage()];}}return ['items'=>$out,'notice'=>'Decisiones por relación conservadas. Corrección de estado sigue siendo separada.'];
 }
 public static function uuid(string $seed):string {$h=hash('sha256','acerca-offline-review-v1:'.$seed);return substr($h,0,8).'-'.substr($h,8,4).'-5'.substr($h,13,3).'-a'.substr($h,17,3).'-'.substr($h,20,12);}
}
