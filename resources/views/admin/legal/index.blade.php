@extends('layouts.admin')
@section('title', $organization ? $organization->name.' · Privacidad' : 'Configuración · Legal')
@section('content')
<div class="legal-admin">
<link rel="stylesheet" href="{{ asset('assets/legal/privacy-editor.css') }}">
<script src="{{ asset('assets/legal/privacy-editor.js') }}?v={{ filemtime(public_path('assets/legal/privacy-editor.js')) }}" defer></script>
@error('document')<x-admin.alert variant="error">{{ $message }}</x-admin.alert>@enderror
<p>Publica sólo documentos revisados. Cada cambio requiere una nueva versión; el contenido publicado se conserva.</p>
@if($organization)<a class="btn btn-secondary" href="{{ auth()->user()->is_super_admin ? route('admin.organizations.show', [$organization, 'section'=>'privacy']) : route('admin.my-business.show') }}">Volver al negocio</a>@endif
<section class="card"><h2>Documentos vigentes</h2>
@foreach($currentDocuments as $type=>$document)<p>{{ \App\Models\LegalDocument::TYPES[$type] }}: @if($document)<a href="{{ $document->publicUrl() }}" target="_blank" rel="noopener">{{ $document->title }} · v{{ $document->version }}</a> · {{ $document->organization_id ? 'Documento del negocio' : 'Global ACERCA' }}@else No disponible @endif</p>@endforeach
</section>
<details class="card legal-version" @if($errors->any() || $sourceDocument) open @endif><summary>Crear una nueva versión</summary>
<form class="legal-edit-form" method="POST" action="{{ $organization ? route('admin.organization-privacy.store', $organization) : route('admin.legal.store') }}">
@formStart('legal-draft-'.($organization?->id ?? 'global')) @csrf
@include('admin.legal.fields', ['draftDocument'=>null])
<button type="submit">Guardar borrador</button>
</form></details>
<h2>Historial de versiones</h2>
@forelse($documents as $document)
<details class="card legal-version"><summary>{{ $document->title }} · v{{ $document->version }} · {{ ['draft'=>'Borrador','published'=>'Publicado','archived'=>'Archivado'][$document->status] }}</summary>
<x-legal-document :document="$document" />
@if($document->status==='draft')
<form class="legal-edit-form" method="POST" action="{{ $organization ? route('admin.organization-privacy.update', [$organization,$document]) : route('admin.legal.update',$document) }}">
@formStart('legal-draft-edit-'.$document->id) @csrf @method('PUT')
@include('admin.legal.fields', ['draftDocument'=>$document])
<button type="submit">Guardar cambios del borrador</button>
</form>
@endif
<div class="actions legal-actions" aria-label="Acciones de la versión">
@if($document->status==='draft')<form method="POST" action="{{ $organization ? route('admin.organization-privacy.publish', [$organization,$document]) : route('admin.legal.publish',$document) }}" data-confirm="¿Publicar esta versión revisada? Su contenido quedará inmutable.">@csrf
@if($organization)<label><input type="checkbox" name="reviewed" value="1" required> He revisado este documento y confirmo su publicación. El contenido publicado quedará inmutable.</label>@endif
<button type="submit">Publicar versión</button></form>@endif
@if($document->status!=='archived')<form method="POST" action="{{ $organization ? route('admin.organization-privacy.archive', [$organization,$document]) : route('admin.legal.archive',$document) }}" data-confirm="¿Archivar? Se usará la siguiente versión vigente o el fallback disponible.">@csrf<button type="submit" class="btn-secondary">Archivar</button></form>@endif
</div></details>
@empty<p>No hay versiones propias. Se usa el fallback global si está publicado.</p>@endforelse
{{ $documents->links() }}
<div class="legal-archive-access"><a class="btn btn-secondary" href="{{ route('admin.legal.index', ['archived'=>1]) }}">Ver archivo</a></div>
@if($organization)<h2>Solicitudes al negocio</h2>@include('admin.privacy.request-list', ['requests'=>$privacyRequests,'manage'=>true])@endif
</div>
<dialog class="privacy-confirm" data-privacy-confirm aria-labelledby="privacy-confirm-title">
<h2 id="privacy-confirm-title">Confirmar sustitución</h2>
<p data-privacy-confirm-message></p>
<div class="privacy-confirm-actions"><button type="button" class="btn-secondary" data-privacy-confirm-decision="cancel" autofocus>Cancelar</button><button type="button" data-privacy-confirm-decision="confirm">Confirmar</button></div>
</dialog>
@endsection
