@props(['organization' => null])
<nav class="legal-links" aria-label="Información legal">
@foreach(\App\Models\LegalDocument::PATHS as $type => $path)
<a href="{{ $organization ? route('legal.organization', [$organization->slug, $path]) : route('legal.global', $path) }}">{{ \App\Models\LegalDocument::TYPES[$type] }}</a>
@endforeach
</nav>
