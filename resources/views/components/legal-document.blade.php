@if($document->isExternal())
<h3>{{ $document->title }} · Versión {{ $document->version }}</h3><p><a href="{{ $document->publicUrl() }}" target="_blank" rel="noopener">Consultar aviso externo del negocio</a></p><p class="muted">El negocio es responsable de mantener este enlace accesible y actualizado. ACERCA conserva esta configuración, no el contenido histórico externo.</p>
@else
@props(['document'])
<article class="legal-document">
<h2>{{ $document->title }}</h2>
<p>Versión {{ $document->version }} · Vigente desde {{ $document->effective_at->format('d/m/Y') }}</p>
@if($document->responsible_name)<p>Responsable: {{ $document->responsible_name }}</p>@endif
@if($document->privacy_email)<p>Privacidad: <a href="mailto:{{ $document->privacy_email }}">{{ $document->privacy_email }}</a></p>@endif
<div class="legal-text">{!! \App\Support\LegalTextFormatter::render($document->content) !!}</div>
@if($document->external_url)<p><a href="{{ $document->external_url }}" rel="noopener noreferrer" target="_blank">Consultar documento externo del responsable</a></p>@endif
</article>

@endif
