<?php
namespace App\Attendance;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** State belongs to one employment, never to a point, day or browser session. */
final class LaborAttendanceState {
 public const LABELS=['entry'=>'Registrar entrada','break_start'=>'Iniciar descanso','break_end'=>'Finalizar descanso','exit'=>'Registrar salida'];
 public const EVENTS=['entry'=>'Entrada','break_start'=>'Inicio de descanso','break_end'=>'Finalización de descanso','exit'=>'Salida'];
 public static function name(?object $stream):string {
  return !$stream?->open_command_id?'idle':($stream->break_command_id?'break':'open');
 }
 public static function actions(string $state):array {
  return match($state){'idle'=>['entry'],'open'=>['break_start','exit'],'break'=>['break_end'],default=>[]};
 }
 public static function incompatibility(string $state,string $kind):?string {
  if(in_array($kind,self::actions($state),true))return null;
  return match($kind){'entry'=>'duplicate_entry','exit'=>$state==='break'?'exit_during_break':'exit_without_entry',
   'break_start'=>$state==='break'?'duplicate_break':'break_without_entry','break_end'=>'break_end_without_start'};
 }
 public static function snapshot(int $org,int $employee,object $period):array {
  if($effective=app(\App\Attendance\Incidents\EffectiveAttendance::class)->snapshot($org,$period))return $effective;
  $s=DB::table('labor_attendance_streams')->where('organization_id',$org)->where('employee_id',$employee)->where('employment_id',$period->id)->first();
  $state=self::name($s);$id=$state==='break'?$s->break_command_id:($s?->open_command_id);
  $at=$id?DB::table('labor_attendance_commands')->where('organization_id',$org)->where('employee_id',$employee)->where('employment_id',$period->id)->where('id',$id)->value('received_at'):null;
  return ['name'=>$state,'label'=>match($state){'idle'=>'Sin jornada activa','open'=>'Jornada activa','break'=>'Descanso en curso'},
   'actions'=>self::actions($state),'since'=>$at?CarbonImmutable::parse($at)->setTimezone($period->calendar_timezone)->format('d/m/Y H:i'):null,
   'time_label'=>$state==='break'?'Inicio del descanso':'Entrada registrada'];
 }
}
