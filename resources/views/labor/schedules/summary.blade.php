@php
 $s=$scheduleSummary;$clock=fn($v)=>$v?\Carbon\CarbonImmutable::parse($v)->setTimezone($s['timezone'])->format('d/m H:i'):null;
 $duration=fn($v)=>$v===null?'No disponible':sprintf('%d min %02d s',intdiv((int)$v,60),(int)$v%60);
 $budget=$s['budget_origin']??$s;
@endphp
<section class="schedule-summary" @if(isset($stateUrl)) data-schedule-summary data-url="{{ $stateUrl }}" @endif aria-label="Horario y descanso">
<p data-planned><strong>Previsto:</strong> {{ $clock($s['planned_start'])&&$clock($s['planned_end'])?$clock($s['planned_start']).' — '.$clock($s['planned_end']):'Sin horario determinado' }}</p>
<p data-programmed>Descanso programado: {{ in_array($budget['resolution'],['indeterminate','legacy'])?'No determinable':($budget['mode']==='flexible'?'Flexible · '.(($budget['budget_seconds']??0)/60).' min':($budget['mode']==='fixed'?'Fijo · '.$clock($budget['break_start']).' — '.$clock($budget['break_end']):'Sin descanso programado')) }}</p>
<p data-consumed>Registrado: {{ $duration($s['closed_seconds']) }}@if($s['active_break']) · En curso: ~{{ $duration($s['open_seconds']) }}@endif</p>
<p data-balance>@if(!$s['complete'])No se puede determinar el saldo.@elseif($s['remaining_seconds']!==null)Quedan {{ $s['active_break']?'~':'' }}{{ $duration($s['remaining_seconds']) }}@if($s['excess_seconds']>0) · Exceso: {{ $duration($s['excess_seconds']) }}@endif @else Saldo no aplicable.@endif</p>
<p data-return @if(!$s['return_at']) hidden @endif>Regreso {{ $s['return_kind'] }}: {{ $clock($s['return_at']) }}@if($s['fixed_return_late_seconds']>0) · Previsto hace {{ $duration($s['fixed_return_late_seconds']) }}@endif</p>
<p data-warning role="status">@if(!$s['complete'])Información parcial o programación indeterminada. Los marcajes reales se conservan.@elseif($s['remaining_seconds']===0.0||$s['remaining_seconds']===0)Tiempo previsto agotado. Registra tu regreso real.@elseif($s['resolution']==='outside')Entrada fuera del intervalo previsto.@endif</p>
<details><summary>Ver horario y descansos</summary><p>Fecha operativa: <span data-operational>{{ $s['resolution']==='legacy'?'No determinada para este registro anterior':$s['operational_date'] }}</span> · {{ $s['timezone'] }}</p><p>{{ $s['provisional']?'La programación se confirmará al registrar entrada.':'Contexto conservado desde la entrada registrada.' }}</p><p>Previsto no significa registrado. El tiempo en curso y el regreso flexible son estimaciones informativas. No calculan descuentos ni nómina.</p><p>Última actualización: <span data-observed>{{ $clock($s['server_now']) }}</span></p>@if($s['fixed_duration_excess']!==null)<p>Exceso de duración frente al descanso fijo: {{ $duration($s['fixed_duration_excess']) }}. Esto es distinto de regresar después de la hora prevista.</p>@endif</details>
</section>
