@extends('layouts.admin')
@section('title', 'Documentos archivados')
@section('content')
<div class="legal-admin">
<a class="btn btn-secondary" href="{{ $organization ? route('admin.organization-privacy.index', $organization) : route('admin.legal.index') }}">Volver a documentos</a>
<p class="muted">Estas versiones se conservan como historial. No están disponibles como documentos vigentes.</p>
@forelse($documents as $document)
<details class="card legal-version">
<summary>{{ $document->title }} · v{{ $document->version }} · Archivado</summary>
<x-legal-document :document="$document" />
<a class="btn btn-secondary" href="{{ $organization ? route('admin.organization-privacy.index', [$organization, 'from'=>$document->id]) : route('admin.legal.index', ['from'=>$document->id]) }}">Crear a partir de este documento</a>
</details>
@empty
<section class="card"><p>No hay documentos archivados.</p></section>
@endforelse
{{ $documents->links() }}
</div>
@endsection
