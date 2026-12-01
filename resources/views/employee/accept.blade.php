@extends('layouts.employee')
@section('title', 'Aceptar acceso personal')
@section('content')
<div class="employee-heading"><div><p class="employee-eyebrow">CONFIRMACIÓN PERSONAL</p><h1>Revisa tu acceso</h1><p>La concesión sólo se habilita cuando la aceptas desde tu cuenta.</p></div></div>
<section class="card employee-form-card"><h2>{{ $grant->organization->name }}</h2><p>Cuenta: <strong>{{ auth()->user()->name }}</strong></p><p>Este acceso abre tu perfil personal en esta organización. Conservas los demás accesos legítimos de tu cuenta.</p>
<form method="POST" action="{{ route('employee.access.accept', $grant->id) }}">@csrf
<input type="hidden" name="organization_id" value="{{ $grant->organization_id }}"><input type="hidden" name="revision" value="{{ $grant->revision }}">
<label for="current-password">Contraseña actual</label><input id="current-password" name="current_password" type="password" autocomplete="current-password" required @error('current_password') aria-invalid="true" @enderror>
<label class="employee-check"><input type="checkbox" name="confirm" value="1" required> Confirmo que me corresponde este acceso personal a {{ $grant->organization->name }}.</label>
<div class="employee-actions"><button type="submit">Aceptar acceso personal</button><a href="{{ route('employee.organizations') }}">Volver a mis organizaciones</a></div>
</form></section>
@endsection
