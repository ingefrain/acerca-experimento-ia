@extends('layouts.employee')
@section('title','Registrar checado')
@section('body-class','attendance-page')
@section('content')
<link rel="stylesheet" href="{{ asset('assets/employee/flow.css') }}"><script src="{{ asset('assets/employee/geolocation.js') }}" defer></script><script src="{{ asset('assets/employee/mark.js') }}" defer></script>
<section class="card"><h1>Registrar checado</h1><h2>{{ $center->name }}</h2><p>{{ $point->name }} · Confirma que estás en este lugar.</p>
@if($confirmation)
<div class="employee-message attendance-feedback" data-result="{{ $confirmation->result }}" role="status" data-receipt-command="{{ $confirmation->command_id }}">
<strong>{{ \App\Attendance\LaborAttendanceState::EVENTS[$confirmation->kind] }} · {{ $confirmation->result==='applied'?'Registro confirmado':'Declaración recibida, pendiente de revisión' }}</strong>
<a class="attendance-receipt-link" href="{{ route('labor.flow.receipt',[$org,$confirmation->command_id]) }}">Ver comprobante</a>
@if($confirmationGeo)<p>Evaluación del servidor: {{ ['interior'=>'compatible con el interior','exterior'=>'compatible con el exterior','indeterminate'=>'indeterminada'][$confirmationGeo->evaluation] }}. La ubicación no certifica presencia.</p>@endif
@if($confirmation->result!=='applied')<p>Tu declaración se conservó sin cambiar el estado válido. Solicita revisión al responsable.</p>@endif
</div>
@endif
@if($periods->count()>1)
<form id="labor-period" method="GET" action="{{ route('labor.flow.mark.show',[$org,$plate]) }}">
<label>Relación laboral<select name="employment_id" required><option value="">Selecciona la relación para este checado</option>@foreach($periods as $p)<option value="{{ $p->id }}" @selected($selected?->id===$p->id)>{{ $p->employer_name }} · Desde {{ $p->starts_on }}{{ $p->ends_on?' · Finaliza '.$p->ends_on:'' }}</option>@endforeach</select></label>
<button type="submit">Consultar estado</button></form>
@elseif($selected)
<p class="attendance-employment">{{ $selected->employer_name }} · Desde {{ $selected->starts_on }}</p>
@else
<p role="status">No tienes una relación laboral vigente autorizada en este punto. Solicita revisión al responsable.</p>
@endif
@if($attendanceState)
<div class="attendance-state" role="status" aria-live="polite" data-attendance-state="{{ $attendanceState['name'] }}">
<strong>{{ $attendanceState['label'] }}</strong>
@if($attendanceState['since'])<span>{{ $attendanceState['time_label'] }}: {{ $attendanceState['since'] }}</span>@endif
</div>
<form data-geolocation="{{ json_encode($geoContext??null) }}" id="labor-mark" data-context="{{ $context }}" method="POST" action="{{ route('labor.flow.mark',$org) }}">@csrf
@if($challenge??null)<input type="hidden" name="challenge" value="{{ $challenge }}">@endif
<input type="hidden" name="employment_id" value="{{ $selected->id }}"><input type="hidden" name="context" value="{{ $context }}"><input type="hidden" name="command_id" value="{{ \Illuminate\Support\Str::uuid() }}"><input type="hidden" name="plate" value="{{ $plate }}"><input type="hidden" name="plate_assignment_id" value="{{ $a->id }}"><input type="hidden" name="declared_at" value="{{ now()->toIso8601String() }}">
<div class="flow-actions attendance-actions" data-action-count="{{ count($attendanceState['actions']) }}">@foreach($attendanceState['actions'] as $kind)<button name="kind" value="{{ $kind }}">{{ \App\Attendance\LaborAttendanceState::LABELS[$kind] }}</button>@endforeach</div>
</form>
@if($geoContext)@include('labor.geo.preview')<p>Se solicitará tu ubicación sólo para este checado. Si no está disponible, conservaremos tu declaración pendiente de revisión; solicita asistencia al responsable.</p>@endif
<p class="attendance-feedback" id="mark-state" role="status" aria-live="polite"></p><button id="mark-retry" type="button" hidden>Consultar o reintentar el mismo checado</button><button id="mark-new" type="button" hidden>Revisar el lugar e iniciar otro intento</button>
@if($scheduleSummary)<link rel="stylesheet" href="{{ asset('assets/employee/schedules.css') }}"><script src="{{ asset('assets/employee/schedule-summary.js') }}" defer></script>
@include('labor.schedules.summary',['stateUrl'=>route('labor.schedules.state',[$org,$plate,'employment_id'=>$selected->id])])
@endif
@elseif($periods->isNotEmpty())<p role="status">Selecciona tu relación para consultar su estado actual.</p>@endif
<p>Se usa la hora de recepción del servidor. Requiere conexión. Si no recibes comprobante, consulta o reintenta el mismo comando.</p><a href="{{ route('labor.flow.history',$org) }}">Mi historial (requiere sesión)</a>
</section>
@endsection
