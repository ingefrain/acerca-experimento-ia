@if(session('activation_link'))
@php($activationUrl = \Illuminate\Support\Facades\Crypt::decryptString(session('activation_link')))
<section class="card activation-notice" aria-label="Enlace de activación">
<h2>Acceso listo para entregar</h2>
<p>Comparte este enlace únicamente con su destinatario. Podrá elegir su contraseña y después iniciar sesión.</p>
<label for="activation-url">Enlace de activación · válido {{ config('acerca.activation_hours') }} horas</label>
<input id="activation-url" class="url" value="{{ $activationUrl }}" readonly>
<p><button type="button" data-copy="{{ $activationUrl }}">Copiar enlace de activación</button></p>
<p class="muted">Se muestra una sola vez. Si lo pierdes, genera otro desde Usuarios. El anterior dejará de funcionar.</p>
</section>
@endif

