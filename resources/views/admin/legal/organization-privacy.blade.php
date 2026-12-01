@extends('layouts.admin')
@section('title', 'Aviso de privacidad del negocio')
@section('subtitle', $organization->name)
@section('content')
<div class="legal-admin">
<link rel="stylesheet" href="{{ asset('assets/legal/privacy-editor.css') }}">
<script src="{{ asset('assets/legal/privacy-editor.js') }}?v={{ filemtime(public_path('assets/legal/privacy-editor.js')) }}" defer></script>
@error('document')<x-admin.alert variant="error">{{ $message }}</x-admin.alert>@enderror
<a class="btn btn-secondary" href="{{ auth()->user()->is_super_admin ? route('admin.organizations.show', [$organization, 'section'=>'privacy']) : route('admin.my-business.show') }}">Volver al negocio</a>
<section class="card">
<h2>Aviso de privacidad del negocio</h2>
<p>Estado: <strong>{{ $currentNotice ? 'Publicado' : ($draftDocument ? 'Borrador' : ($pendingNotice ? 'Publicado · pendiente de vigencia' : 'Sin configurar')) }}</strong></p>
@if($currentNotice)
<p>Versión vigente: {{ $currentNotice->version }} · {{ $currentNotice->effective_at->format('d/m/Y') }}</p>
<a class="btn btn-secondary" href="{{ $currentNotice->publicUrl() }}" target="_blank" rel="noopener">Ver aviso público</a>
@if($draftDocument)<p class="muted">Tienes un borrador sin publicar. El aviso vigente permanece sin cambios.</p>@endif
@else
@if($pendingNotice)<p>La versión {{ $pendingNotice->version }} estará vigente desde {{ $pendingNotice->effective_at->format('d/m/Y') }}.</p>@endif
<p>Las solicitudes desde fichas de producto estarán disponibles cuando publiques un aviso vigente.</p>
@endif
</section>
<details class="card legal-version" @if($errors->hasAny(['type','title','version','content','effective_at','external_url','responsible_name','privacy_email']) || $sourceDocument || (!$currentNotice && !$draftDocument)) open @endif>
<summary @if($draftDocument) class="muted" @endif>{{ $draftDocument ? 'Editar borrador' : ($currentNotice ? 'Crear borrador de nueva versión' : 'Crear aviso') }}</summary>
<form class="legal-edit-form" data-privacy-business-form data-initial-mode="{{ old('delivery_mode', $draftDocument?->delivery_mode ?? $sourceDocument?->delivery_mode ?? '') }}" method="POST" action="{{ $draftDocument ? route('admin.organization-privacy.update', [$organization,$draftDocument]) : route('admin.organization-privacy.store',$organization) }}">
<p>¿Dónde deseas publicar tu aviso?</p>
<div class="privacy-choice-actions">
<button type="button" class="btn-secondary" data-privacy-mode="external" aria-pressed="false"><x-admin.icon name="link" /> Enlace externo</button>
<button type="button" class="btn-secondary" data-privacy-mode="internal" aria-pressed="false"><x-admin.icon name="document" /> Crear en ACERCA</button>
</div>
<input type="hidden" name="delivery_mode" value="{{ old('delivery_mode', $draftDocument?->delivery_mode ?? 'internal') }}">
<div data-privacy-configuration hidden>
<p data-privacy-external class="muted">El negocio es responsable de mantener el enlace accesible y actualizado. ACERCA conserva la URL y la versión de esta configuración, no el contenido histórico de la página externa. Guarda el borrador y confirma su publicación.</p>
<div data-privacy-internal class="privacy-choice-actions">
<button type="button" class="btn-secondary" data-privacy-write>Ya cuento con un aviso</button>
<button type="button" class="btn-secondary" data-privacy-generator-open>Ayúdame a redactar uno provisional</button>
</div>
@formStart('organization-privacy-editor-'.$organization->id) @csrf
@if($draftDocument)@method('PUT')@endif
@include('admin.legal.fields')
<button type="submit">Guardar borrador</button>
</div>
<noscript><p>Activa JavaScript para elegir la modalidad y editar tu aviso.</p></noscript>
</form>
</details>
@if($draftDocument)
<section class="card legal-version" id="privacy-draft-publication">
<h2 tabindex="-1">Publicar aviso</h2>
<p>Revisa el borrador guardado que aparece abajo antes de autorizar su publicación. Al publicarlo, quedará como aviso vigente y no podrá editarse. La versión vigente se conserva mientras tanto.</p>
<form method="POST" action="{{ route('admin.organization-privacy.publish', [$organization,$draftDocument]) }}">
@csrf
<label><input id="privacy-draft-reviewed" type="checkbox" name="reviewed" value="1" required> He revisado el borrador guardado y confirmo su publicación como aviso del negocio.</label>
<button type="submit">Publicar aviso</button>
</form>
</section>
<details class="card legal-version" id="privacy-draft-review"><summary tabindex="-1">Ver borrador guardado · versión {{ $draftDocument->version }}</summary>
<p class="muted">Esta vista previa corresponde al último borrador guardado. Guarda cualquier edición adicional antes de publicar.</p>
<x-legal-document :document="$draftDocument" />
</details>
@endif
@if($documents->count())
<details class="card legal-version"><summary>Versiones conservadas</summary>
@foreach($documents as $document)
<details class="legal-version"><summary>Versión {{ $document->version }} · {{ $document->status === 'archived' ? 'Archivada' : 'Publicada' }} · {{ $document->effective_at->format('d/m/Y') }}</summary><x-legal-document :document="$document" /></details>
@endforeach
{{ $documents->links() }}
</details>
@endif
<div class="legal-archive-access"><a class="btn btn-secondary" href="{{ route('admin.organization-privacy.index', [$organization, 'archived'=>1]) }}">Ver archivo</a></div>
@if($privacyRequests->count())<details class="card legal-version"><summary>Solicitudes de privacidad</summary>@include('admin.privacy.request-list', ['requests'=>$privacyRequests,'manage'=>true])</details>@endif
</div>
<dialog class="privacy-confirm" data-privacy-confirm aria-labelledby="privacy-confirm-title">
<h2 id="privacy-confirm-title">Confirmar sustitución</h2><p data-privacy-confirm-message></p>
<div class="privacy-confirm-actions"><button type="button" class="btn-secondary" data-privacy-confirm-decision="cancel" autofocus>Cancelar</button><button type="button" data-privacy-confirm-decision="confirm">Confirmar</button></div>
</dialog>
@if(session('privacy_draft_saved') && $draftDocument)
<dialog class="privacy-confirm" data-privacy-draft-saved aria-labelledby="privacy-draft-saved-title">
<h2 id="privacy-draft-saved-title">Borrador guardado</h2>
<p>Revisa el contenido antes de publicarlo. Una vez publicado, el aviso quedará inmutable.</p>
<div class="privacy-confirm-actions">
<button type="button" class="btn-secondary" data-privacy-draft-dismiss autofocus>Seguir editando</button>
<button type="button" data-privacy-draft-review>Revisar y publicar</button>
</div>
</dialog>
@endif
@endsection
