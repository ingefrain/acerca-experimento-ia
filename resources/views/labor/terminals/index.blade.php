@extends('layouts.labor-admin')
@section('title','Terminales de checado')
@section('labor-content')
<link rel="stylesheet" href="{{ asset('assets/employee/flow.css') }}">
<section class="card"><h1>Terminales de checado</h1><p>El teléfono del responsable puede mostrar un QR o registrar una declaración asistida. Una terminal compartida usa número y PIN laboral.</p>
@if($points->isNotEmpty())<h2>Activar en este dispositivo</h2><form method="POST" action="{{ route('labor.flow.terminal.activate',$org) }}">@csrf
<label>Lugar<select name="point_id" required>@foreach($points as $p)<option value="{{ $p->id }}">{{ $centers->firstWhere('id',$p->center_id)?->name }} · {{ $p->name }}</option>@endforeach</select></label>
<label>Nombre de la terminal<input name="label" maxlength="80" value="Teléfono del responsable" required></label><label>Modalidad<select name="mode"><option value="portable">Portátil: QR y captura asistida</option><option value="kiosk">Compartida: número y PIN</option></select></label>
<details><summary>Opciones del QR</summary><label>Vigencia (segundos)<input name="challenge_seconds" type="number" value="30" min="15" max="120" required></label></details>
<p>La terminal vence en 8 horas. Cambiar de lugar requiere otra activación. Al elegir compartida se cerrará tu sesión administrativa; para salir necesitarás tu contraseña.</p><button>Activar terminal</button></form>@endif
@if($pinPeriods->isNotEmpty())<details><summary>Preparar o revocar un PIN laboral</summary><p>Comprueba presencialmente a quién entregarás el PIN. No cambia su contraseña global ni constituye aceptación personal.</p><form autocomplete="off" method="POST" action="{{ route('labor.flow.terminal.pin',$org) }}">@csrf<label>Trabajador<select name="employment_id">@foreach($pinPeriods as $p)<option value="{{ $p->id }}">{{ $p->display_name }} · Desde {{ $p->starts_on }}</option>@endforeach</select></label><label>PIN laboral de seis dígitos<input name="pin" type="password" inputmode="numeric" pattern="[0-9]{6}" minlength="6" maxlength="6" autocomplete="new-password"></label><button name="operation" value="set">Establecer PIN</button><button name="operation" value="revoke">Revocar PIN</button></form></details>@endif
<h2>Terminales vigentes</h2>@forelse($terminals as $t)<article><p>{{ $t->label }} · {{ $t->mode==='kiosk'?'Compartida':'Portátil' }}</p><form method="POST" action="{{ route('labor.flow.terminal.revoke',[$org,$t->id]) }}">@csrf<button>Revocar terminal</button></form></article>@empty<p>No hay terminales activas.</p>@endforelse
</section>
@endsection
