@extends('layouts.public', ['seoTitle' => ($document?->title ?? \App\Models\LegalDocument::TYPES[$type]).' | '.($organization?->name ?? 'ACERCA'), 'seoDescription' => (\App\Models\LegalDocument::TYPES[$type]).' de '.($organization?->name ?? 'ACERCA').'.'])
@section('content')
<main class="legal-page">
<a href="{{ route('landing') }}"><img class="legal-brand" src="{{ asset('assets/brand/logo-acerca.png') }}" alt="ACERCA"></a>
@if($organization)<p>{{ $organization->name }}</p>@endif
@if($document)
@if($organization && !$document->organization_id)<p>Se muestra el documento global de ACERCA. El negocio aún no ha publicado un documento propio.</p>@endif
<x-legal-document :document="$document" />
@else
<h1>{{ \App\Models\LegalDocument::TYPES[$type] }}</h1><p>Documento no disponible. Contacta al responsable antes de proporcionar datos personales.</p>
@endif
@auth<p><a href="{{ route('admin.privacy.show') }}">Privacidad y datos · Solicitudes ARCO</a></p>@endauth
</main>
@endsection
