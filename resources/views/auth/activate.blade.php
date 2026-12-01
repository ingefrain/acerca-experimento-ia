<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow"><meta name="referrer" content="no-referrer">
    <title>Activa tu cuenta · ACERCA</title>
    <link rel="icon" href="{{ asset('assets/brand/favicon.ico') }}" type="image/x-icon">
    <link rel="stylesheet" href="{{ asset('assets/admin/admin.css') }}">
<link rel="stylesheet" href="{{ asset('assets/forms/forms.css') }}?v={{ filemtime(public_path('assets/forms/forms.css')) }}">
<link rel="stylesheet" href="{{ asset('assets/legal/legal.css') }}">
<link rel="stylesheet" href="{{ asset('assets/auth/password.css') }}?v={{ filemtime(public_path('assets/auth/password.css')) }}">
</head>
<body><main class="login-shell"><div class="login-panel">
<img class="login-logo" src="{{ asset('assets/brand/logo-acerca.png') }}" alt="ACERCA">
@if($activation)
<h1>Tu negocio, más cerca</h1>
<p>Activa tu acceso a <strong>{{ $activation->organization?->name ?? 'ACERCA' }}</strong>. Elige una contraseña que sólo tú conozcas.</p>
@php($rememberDays = ($activation->user->is_super_admin || $activation->user->isCommercialExecutive()) ? 30 : 90)
<p class="muted">Al activar, tu sesión quedará iniciada en este dispositivo hasta por {{ $rememberDays }} días. En equipos compartidos, cierra sesión al terminar.</p>
@include('admin.agenda.errors')
<form method="POST" action="{{ route('activation.store', $token) }}" data-account-activation novalidate>
@formStart(hash('sha256', (route('activation.store', $token)).'|resources/views/auth/activate.blade.php:0'))
<p class="form-required-note">* Campos obligatorios. Los demás son opcionales.</p>
@csrf
<label for="activation-email">Tu correo *</label><input id="activation-email" type="email" name="email" value="{{ $formState->old('email', $activation->user->email) }}" autocomplete="username" required @fieldAttributes('email', true)>@fieldError('email')
@include('auth.password-fields',['passwordPrefix'=>'activation'])
<p><button type="submit" data-activation-submit>Activar cuenta</button></p>
<x-privacy-notice  />
</form><p class="muted">Este enlace vence el {{ $activation->expires_at->setTimezone(config('acerca.timezone'))->format('d/m/Y H:i') }}.</p>
@else
@if(($unavailableReason ?? null) === 'used')
<h1>Esta invitación ya fue utilizada. Puedes iniciar sesión con tu cuenta</h1>
@elseif(($unavailableReason ?? null) === 'expired')
<h1>Este enlace de invitación ha caducado</h1>
<p>Solicita una nueva invitación a quien te invitó a ACERCA.</p>
@else
<h1>Este enlace ya no está disponible</h1>
<p>Solicita un enlace nuevo a quien te invitó a ACERCA.</p>
@endif
<a class="btn" style="min-height:44px;white-space:normal" href="{{ route('login') }}">Iniciar sesión</a>
@endif
</div></main><x-legal-links /><script src="{{ asset('assets/forms/forms.js') }}?v={{ filemtime(public_path('assets/forms/forms.js')) }}" defer></script>
<script src="{{ asset('assets/auth/password.js') }}?v={{ filemtime(public_path('assets/auth/password.js')) }}" defer></script></body></html>
