@extends('layouts.labor-admin')
@section('title','Mis facultades y delegaciones')
@section('labor-content')
<link rel="stylesheet" href="{{ asset('assets/employee/flow.css') }}">
<section class="card"><h1>Mis facultades y delegaciones</h1><p>Una facultad laboral es independiente de los roles comerciales. Revocar una facultad no revoca la cuenta del destinatario.</p>
@foreach($authorities as $a)<article><h2>{{ \App\Attendance\AuthorityProfiles::label($a->capability) }}</h2><p>{{ \App\Attendance\LaborControl::live($a)?'Vigente':'No vigente' }} · Vence {{ $a->expires_at }}</p><details><summary>⚙ Alcance y delegación</summary><p>Patronal {{ $a->employer_entity_id??'Toda la organización' }} · Centro {{ $a->center_id??'Todos los autorizados' }} · Empleado {{ $a->employee_id??'Todos los autorizados' }}</p>
@if(\App\Attendance\LaborControl::authority(auth()->user(),$org,'authority.delegate',$a->employer_entity_id,$a->center_id,$a->employee_id) && \App\Attendance\LaborControl::live($a))
<form method="POST" action="{{ route('labor.flow.authority.delegate',$org) }}">@csrf<input type="hidden" name="parent_id" value="{{ $a->id }}"><label>Nombre de usuario personal del destinatario<input name="username" required maxlength="160"></label>@include('labor.flow.expiry-fields')<p>La vigencia no puede superar el vencimiento exacto de la facultad de origen: {{ $a->expires_at }} UTC.</p>
<p>Puedes restringir aún más el alcance. Los valores en blanco conservan el alcance de esta facultad.</p><label>Patronal (referencia)<input type="number" min="1" name="employer_entity_id" value="{{ $a->employer_entity_id }}"></label><label>Centro (referencia)<input type="number" min="1" name="center_id" value="{{ $a->center_id }}"></label><label>Empleado (referencia)<input type="number" min="1" name="employee_id" value="{{ $a->employee_id }}"></label><button>Delegar esta facultad</button></form>
@endif
</details><form method="POST" action="{{ route('labor.flow.authority.revoke',[$org,$a->id]) }}">@csrf<button>Revocar mi facultad</button></form></article>@endforeach</section>
<section class="card"><h2>Delegaciones que concedí</h2>@foreach($children as $a)<article><p>{{ \App\Attendance\AuthorityProfiles::label($a->capability) }} · {{ \App\Attendance\LaborControl::live($a)?'Vigente':'No vigente' }} · Vence {{ $a->expires_at }}</p><form method="POST" action="{{ route('labor.flow.authority.revoke',[$org,$a->id]) }}">@csrf<button>Revocar delegación</button></form></article>@endforeach</section>
<script src="{{ asset('assets/employee/authority-profiles.js') }}" defer></script>
@endsection
