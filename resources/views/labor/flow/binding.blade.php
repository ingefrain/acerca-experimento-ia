@extends('layouts.employee')
@section('title','Mi navegador de checado')
@section('content')
<link rel="stylesheet" href="{{ asset('assets/employee/flow.css') }}">
<section class="card"><h1>Mi navegador de checado</h1><p>Esta vinculación sólo permite registrar entradas y salidas. Tu perfil y tus datos requieren iniciar sesión. Usa un navegador de tu confianza.</p>
@if($pending)
<h2>{{ $pending->status==='approved'?'Solicitud autorizada':($pending->status==='pending'?'Esperando autorización':'Solicitud finalizada') }}</h2><p>Vence {{ $pending->expires_at }}. La solicitud corresponde sólo a este navegador y esta organización.</p>
@if($pending->mode==='numeric' && $pending->status==='pending')<p>Muestra en persona este número al responsable: <strong>{{ session('labor_number_'.$org) }}</strong>. El número no es una contraseña.</p>@endif
@if($pending->status==='approved')<form method="POST" action="{{ route('labor.flow.binding.consume',$org) }}">@csrf<input type="hidden" name="request_id" value="{{ $pending->id }}"><button>Finalizar vinculación en este navegador</button></form>@endif
<a href="{{ route('labor.flow.binding',$org) }}">Actualizar estado</a>
@endif
<h2>Solicitar vinculación</h2><p>Modalidad: {{ ['simple'=>'Supervisada simple: el responsable autoriza con un clic.','numeric'=>'Supervisada numérica: coincidencia presencial.','automatic'=>'Automática: requiere tu confirmación explícita.'][$policy->mode] }}</p>
<form method="POST" action="{{ route('labor.flow.binding.request',$org) }}">@csrf
<label>Relación laboral<select name="employment_id" required>@foreach($periods as $p)<option value="{{ $p->id }}">{{ $p->employer_name }} · Desde {{ $p->starts_on }}{{ $p->ends_on?' · Finaliza '.$p->ends_on:'' }}</option>@endforeach</select></label>
@if($centers->count())<label>Centro donde solicitas autorización<select name="center_id"><option value="">Responsable general</option>@foreach($centers as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach</select></label>@endif
<label>Nombre de este navegador<input name="browser_label" required maxlength="80" placeholder="Mi teléfono"></label>
<label><input type="checkbox" name="confirm" value="1" required> Quiero vincular este navegador para checar en esta organización.</label>
<details><summary>⚙ Reemplazar una vinculación anterior</summary><label>Vinculación a reemplazar<select name="replace_credential_id"><option value="">Ninguna</option>@foreach($credentials as $c)<option value="{{ $c->id }}">Vinculación {{ $c->id }} · {{ $c->issued_at }}</option>@endforeach</select></label><p>El reemplazo revoca la anterior al finalizar, no al solicitar.</p></details><button>Solicitar vinculación</button></form></section>
<section class="card"><h2>Mis vinculaciones</h2><p>Si perdiste la respuesta de emisión, el secreto no se recupera: solicita otra vinculación y reemplaza la anterior. Límite actual: {{ $policy->browser_limit }} navegadores.</p>
@foreach($credentials as $c)<article><p>Vinculación {{ $c->id }} · Vence {{ $c->expires_at }} · {{ $c->revoked_at?'Revocada':'Emitida' }}</p>@if(!$c->revoked_at)<form method="POST" action="{{ route('labor.flow.binding.revoke',[$org,$c->id]) }}">@csrf<button>Revocar esta vinculación</button></form>@endif</article>@endforeach</section>
@endsection
