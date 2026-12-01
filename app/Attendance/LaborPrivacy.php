<?php
namespace App\Attendance;
use App\Models\User;
use App\Support\LegalTextFormatter;
use Illuminate\Support\Facades\{DB,Validator};
final class LaborPrivacy {
 public static function html(string $text): string {
  // Existing legal editor's escaped lightweight syntax: no raw HTML, URLs or active attributes.
  return LegalTextFormatter::render($text);
 }
 public function save(User $u,int $org,int $employer,array $data): int {
  LaborControl::enabled($org);
  $d=Validator::make($data,['revision'=>'required|integer|min:0','title'=>'required|string|max:160','text'=>'required|string|max:60000','effective_at'=>'required|date'])->validate();
  return DB::transaction(function()use($u,$org,$employer,$d) {
   LaborControl::actor($u,true);LaborControl::require($u,$org,'privacy.manage',$employer);
   LaborControl::row('employer_entities',$org,$employer);
   $old=DB::table('labor_privacy_drafts')->where('organization_id',$org)->where('employer_entity_id',$employer)->lockForUpdate()->first();
   abort_unless((int)($old->revision??0)===(int)$d['revision'],409,'El borrador cambió. Actualiza antes de guardar.');
   $values=['revision'=>($old->revision??0)+1,'title'=>$d['title'],'content_html'=>self::html($d['text']),'source_text'=>$d['text'],'effective_at'=>\Carbon\CarbonImmutable::parse($d['effective_at'])->utc(),'updated_by'=>$u->id,'updated_at'=>now()];
   if($old){DB::table('labor_privacy_drafts')->where('id',$old->id)->update($values);$id=$old->id;}
   else $id=DB::table('labor_privacy_drafts')->insertGetId($values+['organization_id'=>$org,'employer_entity_id'=>$employer]);
   LaborControl::audit($org,$u->id,'privacy.draft_saved',$id);return $id;
  },3);
 }
 public function publish(User $u,int $org,int $employer,int $revision): object {
  LaborControl::enabled($org);
  return DB::transaction(function()use($u,$org,$employer,$revision) {
   LaborControl::actor($u,true);LaborControl::require($u,$org,'privacy.manage',$employer);
   LaborControl::row('employer_entities',$org,$employer);
   $d=DB::table('labor_privacy_drafts')->where('organization_id',$org)->where('employer_entity_id',$employer)->lockForUpdate()->first();
   abort_unless($d&&$d->revision===$revision,409,'Guarda y revisa el borrador actual antes de publicar.');
   $v=(int)DB::table('labor_privacy_versions')->where('organization_id',$org)->where('employer_entity_id',$employer)->max('version')+1;
   $hash=hash('sha256',json_encode([$d->title,$d->content_html,$d->effective_at],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));
   $id=DB::table('labor_privacy_versions')->insertGetId(['organization_id'=>$org,'employer_entity_id'=>$employer,'version'=>$v,'title'=>$d->title,'content_html'=>$d->content_html,'source_text'=>$d->source_text,'content_hash'=>$hash,'effective_at'=>$d->effective_at,'published_at'=>now(),'published_by'=>$u->id]);
   DB::table('labor_privacy_drafts')->where('id',$d->id)->delete();
   LaborControl::audit($org,$u->id,'privacy.published',$id,['hash'=>$hash]);
   return LaborControl::row('labor_privacy_versions',$org,$id,false);
  },3);
 }
 public function visible(User $u,int $org,int $notice,bool $lock=false): array {
  [$u,$g,$l,$e]=LaborControl::own($u,$org,false,$lock);
  $v=LaborControl::row('labor_privacy_versions',$org,$notice,false);
  abort_unless(DB::table('employments')->where('organization_id',$org)->where('employee_id',$e->id)->where('employer_entity_id',$v->employer_entity_id)->where('status','confirmed')->exists(),403);
  return [$v,$l,$e];
 }
 public function receive(User $u,int $org,int $notice,string $hash): object {
  LaborControl::enabled($org);
  return DB::transaction(function()use($u,$org,$notice,$hash){
   [$v,$l,$e]=$this->visible($u,$org,$notice,true);
   abort_unless(hash_equals($v->content_hash,$hash),409,'La versión presentada no coincide. Abre nuevamente el aviso.');
   $key=['organization_id'=>$org,'employee_id'=>$e->id,'user_id'=>$u->id,'link_id'=>$l->id,'notice_id'=>$v->id];
   $old=DB::table('labor_privacy_receipts')->where($key)->first();if($old)return $old;
   $id=DB::table('labor_privacy_receipts')->insertGetId($key+['content_hash'=>$hash,'received_at'=>now()]);
   LaborControl::audit($org,$u->id,'privacy.received',$id,['notice_id'=>$notice]);
   return DB::table('labor_privacy_receipts')->find($id);
  },3);
 }
 public function assisted(User $u,int $org,int $employee,int $notice,string $reference):void {
  LaborControl::enabled($org);
  Validator::make(['reference'=>$reference],['reference'=>'required|string|min:8|max:160'])->validate();
  DB::transaction(function()use($u,$org,$employee,$notice,$reference){
   LaborControl::actor($u,true);$v=LaborControl::row('labor_privacy_versions',$org,$notice,false);
   LaborControl::require($u,$org,'privacy.manage',$v->employer_entity_id,employee:$employee);
   $e=LaborControl::row('employees',$org,$employee);$i=LaborControl::row('employee_access_identifiers',$org,$e->identifier_id);
   abort_unless($i->user_id===null,409,'Este expediente tiene cuenta. La recepción personal sólo puede registrarla el titular.');
   abort_unless(DB::table('employments')->where('organization_id',$org)->where('employee_id',$employee)->where('employer_entity_id',$v->employer_entity_id)->where('status','confirmed')->exists(),403);
   LaborControl::audit($org,$u->id,'privacy.assisted_delivery',$employee,['notice_id'=>$notice,'content_hash'=>$v->content_hash,'reference'=>$reference,'personal_receipt'=>false]);
  },3);
 }
}
