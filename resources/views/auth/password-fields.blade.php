@php($passwordPrefix = $passwordPrefix ?? 'credential-'.\Illuminate\Support\Str::random(8))
<div data-password-component>
<label for="{{ $passwordPrefix }}-password">Nueva contraseña *</label><div class="auth-password"><input id="{{ $passwordPrefix }}-password" type="password" name="password" autocomplete="new-password" required data-activation-password data-minimum="{{ \App\Security\AccountPasswordRules::MIN }}" data-maximum="{{ \App\Security\AccountPasswordRules::MAX }}" >@include('auth.password-toggle', ['inputId' => $passwordPrefix.'-password'])</div>@error('password')<p role="alert">{{ $message }}</p>@enderror
<ul class="activation-password-rules" data-password-rules aria-label="Requisitos de la contraseña" aria-live="polite">
    <li data-password-rule="minimum"><span aria-hidden="true">○</span><span>Mínimo {{ \App\Security\AccountPasswordRules::MIN }} caracteres.</span><span data-rule-state>Pendiente</span></li>
    <li data-password-rule="uppercase"><span aria-hidden="true">○</span><span>Al menos una letra mayúscula.</span><span data-rule-state>Pendiente</span></li>
    <li data-password-rule="lowercase"><span aria-hidden="true">○</span><span>Al menos una letra minúscula.</span><span data-rule-state>Pendiente</span></li>
    <li data-password-rule="number"><span aria-hidden="true">○</span><span>Al menos un número.</span><span data-rule-state>Pendiente</span></li>
</ul>
<p class="activation-password-limit" data-password-limit role="alert" hidden>La contraseña no puede exceder {{ \App\Security\AccountPasswordRules::MAX }} caracteres.</p>
<label for="{{ $passwordPrefix }}-confirm">Repetir contraseña *</label><div class="auth-password"><input id="{{ $passwordPrefix }}-confirm" type="password" name="password_confirmation" autocomplete="new-password" required data-activation-confirm >@include('auth.password-toggle', ['inputId' => $passwordPrefix.'-confirm'])</div>@error('password_confirmation')<p role="alert">{{ $message }}</p>@enderror
<p class="activation-password-match is-pending" data-password-match role="status" aria-live="polite"><span aria-hidden="true">○</span> Escribe la confirmación para comparar las contraseñas.</p>
</div>
@once<link rel="stylesheet" href="{{ asset('assets/auth/password.css') }}"><script src="{{ asset('assets/auth/password.js') }}" defer></script>@endonce
