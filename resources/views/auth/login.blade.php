@extends('layouts.admin')
@section('title', 'Iniciar sesión')
@section('content')
@php($identityEnabled = \App\Identity\IdentitySupport::enabled())
@php($identityMode = old('mode', request('mode')) === 'employee_number' ? 'employee_number' : ($identityEnabled ? 'unified' : 'legacy'))
@if($identityEnabled)
<nav class="login-segments" aria-label="Forma de iniciar sesión"><a href="{{ route('login',['mode'=>'unified']) }}" @if($identityMode==='unified') aria-current="page" @endif>Correo o usuario</a><a href="{{ route('login',['mode'=>'employee_number']) }}" @if($identityMode==='employee_number') aria-current="page" @endif>Número de empleado</a></nav>
@endif
@if($lockedOut ?? false)
<section class="login-lockout" role="alert" aria-labelledby="login-lockout-title">
    <h2 id="login-lockout-title" data-lockout-title>Acceso temporalmente limitado</h2>
    <p data-lockout-explanation>Por seguridad, hemos limitado temporalmente los intentos de inicio de sesión.</p>
    <p data-lockout-countdown>Podrás intentarlo nuevamente en <strong><span data-lockout-seconds aria-hidden="true">{{ $retryAfter }}</span> segundos<span class="sr-only"> (aproximadamente {{ $retryAfter }} segundos)</span></strong>.</p>
    <p>¿Olvidaste tu contraseña? Puedes recuperarla desde <a href="{{ route('password.request') }}">este enlace</a>.</p>
</section>
@endif

<form class="card" method="POST" action="{{ route('login.store') }}" @if($lockedOut ?? false) data-login-lockout-form @endif>
@formStart(hash('sha256', (route('login.store')).'|resources/views/auth/login.blade.php:0'))
<p class="form-required-note">* Campos obligatorios.</p>

    @csrf
    <input type="hidden" name="mode" value="{{ $identityMode }}">
    @if($identityMode==='unified')
    <label for="identifier">Correo o usuario *</label><input id="identifier" name="identifier" autocomplete="username" autocapitalize="none" spellcheck="false" maxlength="255" required autofocus value="{{ old('identifier', old('username', old('email', request('username', request('email', ''))))) }}">@fieldError('email') @fieldError('username')
    @elseif($identityMode==='employee_number')
    <label for="company_code">Código de empresa *</label><input id="company_code" name="company_code" maxlength="12" required value="{{ old('company_code') }}" autocomplete="organization">
    <label for="employee_number">Número de empleado *</label><input id="employee_number" name="employee_number" type="text" maxlength="32" required value="{{ old('employee_number') }}" autocomplete="username"><p class="muted">Escribe también los ceros iniciales.</p>
    @else
    <label for="email">Correo electrónico *</label>
    <input id="email" name="email" type="email" value="{{ $formState->old('email', $email ?? '') }}" required autofocus @fieldAttributes('email', true)>@fieldError('email')
    @endif

    <label for="password">Contraseña *</label>
    <div class="auth-password"><input id="password" name="password" type="password" autocomplete="current-password" required @fieldAttributes('password', true)>@include('auth.password-toggle', ['inputId' => 'password'])</div>@fieldError('password')

    <label for="remember" style="display:flex;align-items:center;gap:.65rem;min-height:44px">
        <input id="remember" name="remember" type="checkbox" value="1" style="width:auto;flex-shrink:0">
        <span>Mantener sesión iniciada en este dispositivo</span>
    </label>
    <p class="muted" style="font-size:12px;line-height:1.4;margin:4px 0">Actívalo únicamente en un dispositivo de confianza.</p>

    <p>
        @if($lockedOut ?? false)
            <button type="submit" data-login-submit data-retry-after="{{ $retryAfter }}">Entrar</button>
        @else
            <button type="submit">Entrar</button>
        @endif
    </p>
    <details class="login-recovery"><summary>Recuperar acceso</summary><p><a href="{{ route('password.request') }}">Enviar enlace a mi correo</a></p>@if($identityEnabled)<p><a href="{{ route('identity.recover') }}">Usar correo personal o códigos de recuperación</a></p>@endif</details>
</form>
@endsection
@section('styles')<link rel="stylesheet" href="{{ asset('assets/auth/login.css') }}"><link rel="stylesheet" href="{{ asset('assets/auth/password.css') }}"><link rel="stylesheet" href="{{ asset('assets/auth/login-lockout.css') }}">@endsection
@push('scripts')<script src="{{ asset('assets/auth/password.js') }}" defer></script>@if($lockedOut ?? false)<script src="{{ asset('assets/auth/login-lockout.js') }}" defer></script>@endif @endpush
