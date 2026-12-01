<?php
namespace App\Attendance;
use DateTimeZone;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
final class LaborTimezones {
 public static function mexico():array {
  $names=['America/Mexico_City'=>'Ciudad de México (centro)','America/Cancun'=>'Cancún · Quintana Roo','America/Merida'=>'Mérida · Yucatán','America/Monterrey'=>'Monterrey','America/Matamoros'=>'Matamoros · frontera','America/Chihuahua'=>'Chihuahua','America/Ciudad_Juarez'=>'Ciudad Juárez · frontera','America/Ojinaga'=>'Ojinaga · frontera','America/Mazatlan'=>'Mazatlán · Sinaloa','America/Hermosillo'=>'Hermosillo · Sonora','America/Tijuana'=>'Tijuana · Baja California','America/Bahia_Banderas'=>'Bahía de Banderas'];
  $out=[];foreach(DateTimeZone::listIdentifiers(DateTimeZone::PER_COUNTRY,'MX') as $zone)$out[$zone]=$names[$zone]??str_replace('_',' ',basename($zone));asort($out);return ['America/Mexico_City'=>$names['America/Mexico_City']]+$out;
 }
 public static function options(?string $existing=null):array {$out=self::mexico();if($existing&&!isset($out[$existing])&&in_array($existing,DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC),true))$out[$existing]=str_replace('_',' ',basename($existing)).' (zona existente)';return $out;}
 public static function validateSelection(int $org,string $zone):void {
  if(isset(self::mexico()[$zone]))return;
  foreach(['employments','labor_schedule_versions'] as $table){
   if(DB::table($table)->where('organization_id',$org)->where('calendar_timezone',$zone)->exists())return;
  }
  foreach(DB::table('labor_schedule_templates')->where('organization_id',$org)->whereNotNull('draft_json')->pluck('draft_json') as $draft){
   if((json_decode($draft,true)['calendar_timezone']??null)===$zone)return;
  }
  throw ValidationException::withMessages(['schedule'=>'Selecciona una zona del catálogo de México o conserva una zona ya registrada en esta organización.']);
 }
}
