<?php
namespace App\Attendance\Journeys;
use Carbon\CarbonImmutable as Time;
final class JourneyPresentation {
 public static function duration($v):string {if($v===null)return 'Sin determinar';$v=(int)$v;return ($v<0?'−':'').intdiv(abs($v),3600).' h '.str_pad((string)intdiv(abs($v)%3600,60),2,'0',STR_PAD_LEFT).' min '.str_pad((string)(abs($v)%60),2,'0',STR_PAD_LEFT).' s';}
 public static function time(?string $s,string $zone):string{return $s?Time::parse($s,'UTC')->setTimezone($zone)->format('d/m/Y H:i:s'):'Sin registrar';}
 public static function finding(string $code):string {
  return match($code){'break_budget_excess'=>'Descanso acumulado superior al previsto; diferencia informativa','fixed_break_duration_excess'=>'Duración de descanso superior a la programada; diferencia informativa','missing_entry'=>'Falta una entrada aplicada','missing_exit'=>'Falta una salida aplicada','missing_break_start'=>'Falta el inicio de un descanso','missing_break_end'=>'Falta el regreso de un descanso','clock_order_conflict'=>'Los instantes registrados tienen un orden incompatible; revisar','schedule_legacy'=>'Sin contexto histórico de horario; no se reconstruye con reglas actuales','schedule_indeterminate'=>'Programación indeterminada','schedule_unscheduled'=>'Sin horario asignado','schedule_day_off'=>'Día sin trabajo programado; hechos conservados','schedule_employment_inactive'=>'Contexto de relación no vigente','outside_schedule_review'=>'Tiempo fuera de horario por revisar; no son horas extraordinarias reconocidas','entry_outside_tolerance'=>'Entrada fuera de la tolerancia informativa','exit_outside_tolerance'=>'Salida fuera de la tolerancia informativa',default=>str_starts_with($code,'pending_')?'Declaración pendiente de revisión, excluida del tiempo aplicado':'Información por revisar'};
 }
}
