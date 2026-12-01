<?php
namespace App\Attendance\Schedules;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class ScheduleDefinition {
 public static function invalid(string $message):never {throw ValidationException::withMessages(['schedule'=>$message]);}
 public static function normalize(array $input):array {
  $v=Validator::make($input,['calendar_timezone'=>'required|timezone','tolerance_mode'=>'required|in:inherit,own','entry_tolerance'=>'nullable|integer|min:0|max:1440','exit_tolerance'=>'nullable|integer|min:0|max:1440','expected_breaks'=>'nullable|integer|min:1|max:100','warning_minutes'=>'nullable|integer|min:1|max:1439','days'=>'required|array|size:7','days.*.weekday'=>'required|integer|min:1|max:7|distinct','days.*.working_day'=>'required|boolean','days.*.break_mode'=>'required|in:none,fixed,flexible'])->validate();
  $out=['calendar_timezone'=>$v['calendar_timezone'],'tolerance_mode'=>$v['tolerance_mode']];
  foreach(['entry_tolerance','exit_tolerance','expected_breaks','warning_minutes'] as $f)$out[$f]=isset($v[$f])?(int)$v[$f]:null;
  if($out['tolerance_mode']==='inherit'&&($out['entry_tolerance']!==null||$out['exit_tolerance']!==null))self::invalid('La herencia no admite tolerancias propias.');
  $fields=['start_minute','end_minute','end_offset','break_start','break_start_offset','break_end','break_end_offset','budget_minutes'];$days=[];
  foreach($input['days'] as $raw){
   $d=['weekday'=>(int)$raw['weekday'],'working_day'=>(int)$raw['working_day'],'break_mode'=>$raw['break_mode']];
   foreach($fields as $f){$val=$raw[$f]??null;if($val==='')$val=null;if($val!==null&&filter_var($val,FILTER_VALIDATE_INT)===false)self::invalid('Las horas y minutos deben ser enteros.');$d[$f]=$val===null?null:(int)$val;}
   foreach(['start_minute','end_minute','break_start','break_end'] as $f)if($d[$f]!==null&&($d[$f]<0||$d[$f]>1439))self::invalid('Hora fuera de rango.');
   foreach(['end_offset','break_start_offset','break_end_offset'] as $f)if($d[$f]!==null&&!in_array($d[$f],[0,1],true))self::invalid('El día de regreso debe ser hoy o el día siguiente.');
   if(!$d['working_day']){if($d['break_mode']!=='none'||array_filter(array_intersect_key($d,array_flip($fields)),fn($v)=>$v!==null))self::invalid('Un día libre no admite horas ni descanso programado.');}
   else {
    if($d['start_minute']===null||$d['end_minute']===null||$d['end_offset']===null)self::invalid('Indica entrada y salida.');
    $end=$d['end_minute']+1440*$d['end_offset'];if($end<=$d['start_minute']||$end-$d['start_minute']>=1440)self::invalid('La jornada prevista debe durar menos de 24 horas y terminar después de iniciar.');
   }
   if($d['break_mode']!=='fixed'&&array_filter([$d['break_start'],$d['break_end'],$d['break_start_offset'],$d['break_end_offset']],fn($v)=>$v!==null))self::invalid('La modalidad seleccionada no admite horas fijas de descanso.');
   if($d['break_mode']!=='flexible'&&$d['budget_minutes']!==null)self::invalid('Sólo el descanso flexible admite minutos diarios.');
   if($d['break_mode']==='flexible'&&($d['budget_minutes']===null||$d['budget_minutes']<1||$d['budget_minutes']>$end-$d['start_minute']))self::invalid('Los minutos de descanso deben caber en la jornada prevista.');
   if($d['break_mode']==='fixed'){
    foreach(['break_start','break_end','break_start_offset','break_end_offset'] as $f)if($d[$f]===null)self::invalid('Indica inicio y regreso del descanso fijo.');
    $a=$d['break_start']+1440*$d['break_start_offset'];$b=$d['break_end']+1440*$d['break_end_offset'];if($a<$d['start_minute']||$b>$end||$b<=$a)self::invalid('El descanso fijo debe estar dentro del horario previsto.');
   }
   if($d['break_mode']==='flexible'&&$out['warning_minutes']!==null&&$out['warning_minutes']>=$d['budget_minutes'])self::invalid('El aviso debe ser menor que la bolsa diaria.');
   $days[$d['weekday']]=$d;
  }
  ksort($days);if(!array_filter($days,fn($d)=>$d['working_day']))self::invalid('Selecciona al menos un día laboral.');
  foreach($days as $i=>$d){$next=$days[$i%7+1];if($d['working_day']&&$next['working_day']&&$d['end_minute']+1440*$d['end_offset']>1440+$next['start_minute'])self::invalid('Los turnos de días consecutivos se solapan.');}
  $out['days']=array_values($days);return $out;
 }
 public static function json(array $value):string {return json_encode($value,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);}
}
