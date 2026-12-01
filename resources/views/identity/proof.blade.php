@extends('layouts.employee')
@section('title','Evidencia personal de recuperación')
@section('content')
<form class="card" method="POST" action="{{ route('identity.case.prove',request()->route('case')) }}">@csrf<h1>Comprobar mi factor personal</h1><p>Esta acción consume un código de recuperación y permite continuar la revisión independiente. No cambia tu contraseña ni concede acceso a la empresa.</p><label>Mi código personal<input name="recovery_code" maxlength="100" autocomplete="off" required></label><button class="btn btn-primary">Aportar evidencia al caso</button></form>
@endsection
