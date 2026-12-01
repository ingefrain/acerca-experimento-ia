@extends('layouts.admin')
@section('title', $microsite->title)
@section('subtitle', 'Contenido y enlaces del micrositio')
@section('content')
@include('admin.microsites.editor-assets')
@php
    $linkTypes = ['url'=>'Sitio web / enlace', 'whatsapp'=>'WhatsApp', 'instagram'=>'Instagram', 'facebook'=>'Facebook', 'maps'=>'Ubicación', 'reviews'=>'Reseñas', 'menu'=>'Menú', 'appointment'=>'Agenda'];
    if (! $agendaUrl) unset($linkTypes['appointment']);
@endphp
<div class="page-intro"><div><h2>{{ $microsite->organization->name }}</h2><p>{{ $microsite->description ?: 'Sin descripción' }}</p></div><div class="actions microsite-detail-actions">@can('update', $microsite)<x-admin.button :href="route('admin.microsites.edit', $microsite)">Editar micrositio</x-admin.button>@endcan
<x-admin.button variant="secondary" :href="route('microsites.public', $microsite->slug)" target="_blank" rel="noopener noreferrer">Ver micrositio</x-admin.button><x-admin.public-link-actions :url="route('microsites.public', $microsite->slug)" :qr-url="route('admin.microsites.share-qr', $microsite)" :name="$microsite->title" /><x-admin.button variant="ghost" :href="route('admin.microsites.index')">Volver</x-admin.button></div></div>
@include('admin.microsites.privacy-notice')
<div class="detail-grid"><div class="card"><h2>Información general</h2><dl><dt>Tipo</dt><dd>{{ $microsite->kind === 'product' ? 'Ficha de producto' : 'Micrositio' }}</dd><dt>Organización</dt><dd>{{ $microsite->organization->name }}</dd><dt>Sucursal</dt><dd>{{ $microsite->branch?->name ?? '—' }}</dd><dt>Slug</dt><dd>{{ $microsite->slug }}</dd><dt>URL pública</dt><dd><a class="url" href="{{ route('microsites.public', $microsite->slug) }}" target="_blank" rel="noopener noreferrer">{{ route('microsites.public', $microsite->slug) }}</a></dd><dt>Descripción</dt><dd>{{ $microsite->description ?: '—' }}</dd><dt>Estado</dt><dd><x-admin.badge :status="$microsite->is_active ? 'active' : 'inactive'" /></dd></dl></div>
<div class="card"><h2>Vista previa de marca</h2>@if($microsite->cover_path)<p><img class="cover-preview" src="{{ asset('storage/'.$microsite->cover_path) }}" alt="Portada actual"></p>@endif @if($microsite->logo_path)<p><img class="logo-preview" src="{{ asset('storage/'.$microsite->logo_path) }}" alt="Logo actual"></p>@endif @unless($microsite->cover_path || $microsite->logo_path)<p class="muted">Añade un logo o una portada desde la edición para personalizar este micrositio.</p>@endunless</div></div>
<div class="section-heading"><h2>Links del micrositio</h2><p>Cada enlace abre un destino. Activo: visible en el micrositio público. Inactivo: se conserva sin mostrarse. La posición menor aparece primero; guarda para aplicar los cambios.</p></div>
@foreach($microsite->links as $link)
@cannot('operate')<p>{{ $link->type }} · <a href="{{ $link->url }}">{{ $link->url }}</a> · Orden {{ $link->sort_order }}</p>@endcannot
<div class="card"><div class="record-top"><h3>{{ $link->label }}</h3><x-admin.badge :status="$link->is_active ? 'active' : 'inactive'" /></div>@can('operate')<form method="POST" action="{{ route('admin.microsites.links.update', [$microsite, $link]) }}">
@formStart(hash('sha256', (route('admin.microsites.links.update', [$microsite, $link])).'|resources/views/admin/microsites/show.blade.php:0'))
<p class="form-required-note">* Campos obligatorios. Los demás son opcionales.</p>

    @csrf @method('PUT')
    <div class="grid">
        <div><label for="type-{{ $link->id }}">Tipo *</label><select id="type-{{ $link->id }}" name="type" data-link-type required @fieldAttributes('type', true)>@foreach(($link->type === 'appointment' && ! $agendaUrl ? $linkTypes + ['appointment'=>'Agenda · enlace existente'] : $linkTypes) as $type=>$typeLabel)<option value="{{ $type }}"  @selected($formState->hasOld('type') ? (string) $formState->old('type') === (string) (($type)) : ($link->type === $type))>{{ $typeLabel }}</option>@endforeach</select>@fieldError('type')</div>
        <div><label for="label-{{ $link->id }}">Etiqueta *</label><input id="label-{{ $link->id }}" name="label" data-link-label value="{{ $formState->old('label', ($link->label)) }}" required @fieldAttributes('label', true)>@fieldError('label')</div>
        <div><label for="url-{{ $link->id }}">URL *</label><input id="url-{{ $link->id }}" name="url" type="url" data-link-url value="{{ $formState->old('url', ($link->url)) }}" required @fieldAttributes('url', true)>@fieldError('url')</div>
        @include('admin.microsites.link-icon', ['currentType'=>$formState->old('type', $link->type)])
        <div><label for="order-{{ $link->id }}">Posición *</label><input id="order-{{ $link->id }}" name="sort_order" type="number" min="-100000" max="100000" value="{{ $formState->old('sort_order', ($link->sort_order)) }}" required @fieldAttributes('sort_order', true)>@fieldError('sort_order')</div>
        <div><x-admin.switch :required="true" :form-state="$formState" name="is_active" label="Estado" id="active-{{ $link->id }}" :checked="$link->is_active" on="Activo" off="Inactivo" /></div>
    </div><p><button type="submit">Guardar link</button></p>
</form>@endcan
</div>
@endforeach
@if($microsite->links->isEmpty())<x-admin.empty-state title="Aún no hay links" description="Agrega un botón para conectar a tus visitantes con el negocio." />@endif
@can('operate')<div class="section-heading"><h2>Agregar link</h2></div>@endcan
@can('operate')<form class="card" data-new-link data-agenda-url="{{ $agendaUrl }}" method="POST" action="{{ route('admin.microsites.links.store', $microsite) }}">
@formStart(hash('sha256', (route('admin.microsites.links.store', $microsite)).'|resources/views/admin/microsites/show.blade.php:2'))
<p class="form-required-note">* Campos obligatorios. Los demás son opcionales.</p>
@csrf
    <div class="grid">
        <div><label for="type">Tipo *</label><select id="type" name="type" data-link-type required @fieldAttributes('type', true)>@foreach($linkTypes as $type=>$typeLabel)<option value="{{ $type }}"  @selected($formState->hasOld('type') ? (string) $formState->old('type') === (string) (($type)) : ($formState->old('type') === $type))>{{ $typeLabel }}</option>@endforeach</select>@fieldError('type')</div>
        <div><label for="label">Etiqueta *</label><input id="label" name="label" data-link-label value="{{ $formState->old('label') }}" required @fieldAttributes('label', true)>@fieldError('label')</div>
        <div><label for="url">URL *</label><input id="url" name="url" type="url" data-link-url value="{{ $formState->old('url') }}" required @fieldAttributes('url', true)>@fieldError('url')</div>
        @include('admin.microsites.link-icon', ['currentType'=>$formState->old('type', 'url')])
        <div><label for="sort_order">Posición *</label><input id="sort_order" name="sort_order" type="number" min="-100000" max="100000" value="{{ $formState->old('sort_order', 0) }}" required @fieldAttributes('sort_order', true)>@fieldError('sort_order')</div>
        <div><x-admin.switch :required="true" :form-state="$formState" name="is_active" label="Estado" :checked="true" id="is_active" on="Activo" off="Inactivo" /></div>
    </div><p><button type="submit">Agregar link</button></p>
</form>@endcan
@endsection
