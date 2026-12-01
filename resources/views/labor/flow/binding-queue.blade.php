@extends('layouts.labor-admin')
@section('title','Autorizar navegadores')
@section('labor-content')
<link rel="stylesheet" href="{{ asset('assets/employee/flow.css') }}">
<div data-admin-region><section class="card"><a href="{{ route('labor.flow.hub') }}">Gestión laboral</a><h1>Autorizar navegadores</h1><p>Revisa la persona y el navegador. Sólo aparecen solicitudes dentro de tus centros y empleados autorizados.</p>
@forelse($requests as $b)<article><h2>{{ $b->display_name }} · {{ $b->employee_number }}</h2><p>{{ $b->browser_label }} · Solicitado {{ \Carbon\CarbonImmutable::parse($b->created_at)->locale('es')->diffForHumans() }} · Vence {{ $b->expires_at }}</p><form data-admin-async data-submit-local method="POST" action="{{ route('labor.flow.binding.decide',[$org,$b->id]) }}">@csrf
@if($b->mode==='numeric')<label>Número mostrado presencialmente por el titular<input name="number" inputmode="numeric" pattern="[0-9]{4}" maxlength="4"></label><p>Coincidencia numérica reforzada; {{ $b->max_attempts-$b->attempts }} intentos disponibles.</p>@endif
<button name="decision" value="approve">Autorizar</button> <button name="decision" value="reject">Rechazar</button></form></article>@empty<p>No hay solicitudes pendientes dentro de tu alcance.</p>@endforelse</section>
@if($canConfigure)<details class="card"><summary>⚙ Configuración avanzada de vinculación</summary><form method="POST" action="{{ route('labor.flow.binding.configure',$org) }}">@csrf<input type="hidden" name="revision" value="{{ $policy->revision }}">
<label>Modalidad<select name="mode">@foreach(['simple'=>'Supervisada simple (recomendada)','numeric'=>'Supervisada numérica presencial','automatic'=>'Automática con aceptación del titular'] as $k=>$label)<option value="{{ $k }}" @selected($policy->mode===$k)>{{ $label }}</option>@endforeach</select></label>
<label>Vigencia de solicitud (minutos)<input type="number" name="request_minutes" min="1" max="15" value="{{ $policy->request_minutes }}" required></label><label>Intentos numéricos<input type="number" name="attempts" min="1" max="5" value="{{ $policy->attempts }}" required></label><label>Límite de navegadores<input type="number" name="browser_limit" min="1" max="10" value="{{ $policy->browser_limit }}" required></label><label>Vigencia de credencial (días)<input type="number" name="credential_days" min="1" max="180" value="{{ $policy->credential_days }}" required></label><button>Guardar configuración</button></form></details>@endif
</div>
@endsection
