@props(['organization' => null])
<p class="privacy-notice">Consulta el <a href="{{ $organization ? route('legal.organization', [$organization->slug, 'privacy']) : route('legal.global', 'privacy') }}" target="_blank" rel="noopener noreferrer">aviso de privacidad</a> para conocer el tratamiento de tus datos. Consultarlo no registra una aceptación contractual.</p>
