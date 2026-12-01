@extends('layouts.employee')
@section('title', 'Seguridad de mi cuenta')
@section('content')
<div class="employee-heading"><div><p class="employee-eyebrow">SEGURIDAD DE MI CUENTA</p><h1>Cambiar contraseña</h1><p>Este cambio se aplica a tu cuenta de Acerca en todas tus organizaciones.</p></div></div>
<section class="card employee-form-card"><h2>Elige una contraseña nueva</h2><p id="password-rules">Usa entre 8 y 72 caracteres, con mayúsculas, minúsculas y números.</p>
<form method="POST" action="{{ route('employee.password.update') }}">@csrf @method('PUT')
<input type="hidden" name="organization_id" value="{{ $grant->organization_id }}">
<label for="current-password">Contraseña actual</label><input id="current-password" name="current_password" type="password" autocomplete="current-password" required>
@include('auth.password-fields',['passwordPrefix'=>'employee'])
<p class="employee-note">Conservarás esta sesión. Las otras sesiones protegidas deberán iniciar sesión de nuevo.</p>
<div class="employee-actions"><button type="submit">Guardar contraseña</button><a href="{{ route('employee.home') }}">Volver a mi perfil</a></div>
</form></section>
@endsection
