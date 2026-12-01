@extends('layouts.admin')
@section('title', 'Recuperar contraseña')
@section('content')
<form class="card" method="POST" action="{{ route('password.email') }}">
    @formStart('password-recovery')
    @csrf
    <p>Introduce tu correo para solicitar un enlace temporal.</p>
    <label for="recovery-email">Correo electrónico *</label>
    <input id="recovery-email" type="email" name="email" autocomplete="username" required maxlength="255" value="{{ $formState->old('email') }}" @fieldAttributes('email', true)>@fieldError('email')
    <p><button type="submit">Enviar enlace</button></p>
    <a href="{{ route('login') }}">Volver al inicio de sesión</a>
</form>
@endsection
