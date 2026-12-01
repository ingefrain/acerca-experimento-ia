<section data-schedule-review><h2 id="schedule-review-title">Revisar antes de guardar</h2><p>{{ $d['name']??'Cambio de horario' }}</p><p>Trabajadores seleccionados: {{ $review['count'] }}</p><ul>@foreach($review['people'] as $p)<li>{{ $p->display_name }} · Relación desde {{ $p->starts_on }}</li>@endforeach</ul>
@if($review['from'])<p>Desde {{ $review['from'] }}{{ $review['until']?' hasta '.\Carbon\CarbonImmutable::parse($review['until'])->subDay()->toDateString():' sin fecha final' }}.</p>@endif
@if(isset($d['definition']))
<details><summary>Programación que se guardará</summary><ul class="schedule-review-days">
@foreach($d['definition']['days'] as $day)
@if($day['working_day'])
@php($clock=fn($v)=>sprintf('%02d:%02d',intdiv((int)$v,60),(int)$v%60))
<li>{{ ['Lunes','Martes','Miércoles','Jueves','Viernes','Sábado','Domingo'][$day['weekday']-1] }}: {{ $clock($day['start_minute']) }}–{{ $clock($day['end_minute']) }}{{ ($day['end_offset']??0)?' (salida al día siguiente)':'' }}.
@if($day['break_mode']==='fixed') Descanso {{ $clock($day['break_start']) }}{{ ($day['break_start_offset']??0)?' (+1 día)':'' }}–{{ $clock($day['break_end']) }}{{ ($day['break_end_offset']??0)?' (+1 día)':'' }}.
@elseif($day['break_mode']==='flexible') Descanso acumulable: {{ $day['budget_minutes'] }} min.
@else Sin descanso programado.
@endif</li>
@endif
@endforeach</ul><p>Esta programación sustituirá la edición propuesta desde su vigencia. Los eventos y contextos históricos se conservan.</p></details>
@endif
<p>{{ $review['notice'] }}</p>@if($review['exceptions_preserved']&&$d['action']!=='cancel')<p>{{ $review['exceptions_preserved'] }} relaciones conservan excepciones con sus vigencias.</p>@endif
@if(($d['action']??'')==='save' && !$review['count'])<p>El horario quedará disponible para asignarlo después. No es un borrador.</p>@endif<p>Operación: {{ ['save'=>'Guardar horario','draft'=>'Borrador previo','assign'=>'Asignar horario','exception'=>'Excepción individual','cancel'=>'Volver al horario habitual','archive'=>'Archivar','policy'=>'Parámetros de la organización'][$d['action']] }}</p><p>Motivo: {{ $d['reason'] }}</p><form data-admin-async data-idempotent="true" data-submit-local method="POST" action="{{ route('labor.schedules.save',$org) }}">@csrf<input type="hidden" name="payload" value="{{ \App\Attendance\Schedules\ScheduleDefinition::json($d) }}"><input type="hidden" name="preview" value="{{ $review['token'] }}"><div class="form-actions"><button type="button" class="btn btn-secondary" data-review-cancel>Volver</button><button type="submit">{{ $review['count']?'Guardar y asignar':'Guardar' }}</button></div></form><a href="{{ route('labor.schedules.index',$org) }}" class="btn btn-secondary" data-review-fallback>Volver sin guardar</a></section>
