@extends('layouts.admin')
@section('title', $menu->exists ? 'Configuración del menú' : ($initialCreate ? 'Crea tu primer menú' : 'Crear menú'))
@section('subtitle', $menu->exists ? 'Ajusta los datos y la modalidad de publicación' : 'Prepara la carta digital de tu negocio')
@section('styles')
<link rel="stylesheet" href="{{ asset('assets/admin/menu-editor.css') }}?v={{ filemtime(public_path('assets/admin/menu-editor.css')) }}">
@endsection
@section('content')
@if($menu->exists)
    <div class="menu-settings-page">
    <div class="page-intro menu-settings-page-intro">
        <div><h2>Configuración del menú</h2><p>Administra los datos y la publicación de {{ $menu->name }}.</p></div>
        @can('create', \App\Models\Menu::class)
            @can('contracted-module', 'menus')
                <x-admin.button variant="secondary" :href="route('admin.menus.create')"><x-admin.icon name="plus" size="17" /> Crear otro menú</x-admin.button>
            @endcan
        @endcan
    </div>
    <div class="card menu-settings-card">
        @include('admin.menus.settings-form')
    </div>
    </div>
@else
@can('operate')
<form class="card menu-initial-form" method="POST" action="{{ route('admin.menus.store') }}" data-initial-menu-form data-max-image-bytes="{{ $mediaLimits->imageBytes() }}" data-max-pdf-bytes="{{ $mediaLimits->pdfBytes() }}">
    @formStart(hash('sha256', route('admin.menus.store').'|resources/views/admin/menus/form.blade.php:initial'))
    @csrf
    <h2>{{ $initialCreate ? 'Crea tu primer menú' : 'Nuevo menú' }}</h2>
    @if(auth()->user()?->is_super_admin)
        <div class="grid">
            <div><label for="organization_id">Organización *</label><select id="organization_id" name="organization_id" required @fieldAttributes('organization_id', true)><option value="">Selecciona una organización</option>@foreach($organizations as $organization)<option value="{{ $organization->id }}" @selected($formState->old('organization_id') == $organization->id)>{{ $organization->name }}</option>@endforeach</select>@fieldError('organization_id')</div>
            <div><label for="branch_id">Sucursal opcional</label><select id="branch_id" name="branch_id" @fieldAttributes('branch_id', true)><option value="">Sin sucursal</option>@foreach($branches as $branch)<option value="{{ $branch->id }}" @selected($formState->old('branch_id') == $branch->id)>{{ $branch->organization->name }} · {{ $branch->name }}</option>@endforeach</select>@fieldError('branch_id')</div>
        </div>
    @else
        <input type="hidden" name="organization_id" value="{{ $organizations->first()?->id }}">
        <p class="menu-context-note">Se creará para <strong>{{ $organizations->first()?->name }}</strong>.</p>
    @endif
    <div>
        <label for="name">Nombre de la carta *</label>
        <input id="name" name="name" value="{{ $formState->old('name') }}" required maxlength="255" autocomplete="organization" @fieldAttributes('name', true)>
        @fieldError('name')
    </div>
    <div class="menu-initial-upload">
        <label for="initial-menu-images">Menú visual <span>(opcional)</span></label>
        <input type="hidden" name="display_mode" value="visual" data-initial-display-mode>
        <input id="initial-menu-images" data-initial-images disabled type="file" accept=".jpg,.jpeg,.png,.webp,.pdf,image/jpeg,image/png,image/webp,application/pdf" multiple hidden>
        <div class="menu-dropzone menu-initial-dropzone" data-initial-dropzone role="button" tabindex="0" aria-controls="initial-menu-images">
            <span class="menu-dropzone-icon" aria-hidden="true">↑</span>
            <strong>Arrastra archivos aquí o haz clic para seleccionarlos</strong>
            <span class="menu-dropzone-status" data-initial-dropzone-hint>JPG, PNG, WebP y PDF · Puedes combinar imágenes con un PDF</span>
        </div>
        <ul class="menu-initial-file-list" data-initial-file-list></ul>
        <label class="menu-initial-empty-choice"><input type="checkbox" data-create-empty> Crear el menú vacío, sin archivos</label>
        @fieldError('initial_images')
        @fieldError('initial_images.*')
        <p class="menu-media-note">Las imágenes se optimizan y cargan individualmente; el PDF se procesa en segundo plano y sus páginas se agregan a la misma cuadrícula. Puedes combinar imágenes con un PDF. También puedes crear el menú vacío y agregar páginas después. Máximo {{ number_format($mediaLimits->imageBytes() / 1024 / 1024, 1) }} MB por imagen y {{ number_format($mediaLimits->pdfBytes() / 1024 / 1024, 1) }} MB por PDF; un PDF por envío.</p>
    </div>
    <p data-initial-status role="status" aria-live="polite"></p>
    <noscript><p>Crea el menú vacío. Activa JavaScript para cargar las imágenes por separado desde el gestor.</p></noscript>
    <div class="actions form-actions"><button type="submit">Crear menú</button><x-admin.button variant="secondary" :href="route('admin.menus.index')">Cancelar</x-admin.button></div>
</form>
@endcan
@endif
@endsection

@if($menu->exists)
@push('scripts')
<script src="{{ asset('assets/admin/menu-status.js') }}?v={{ filemtime(public_path('assets/admin/menu-status.js')) }}" defer></script>
@endpush
@else
@push('scripts')
<script src="{{ asset('assets/vendor/sortablejs/Sortable.min.js') }}" defer></script>
<script type="module" src="{{ asset('assets/admin/menu-media.js') }}?v={{ filemtime(public_path('assets/admin/menu-media.js')) }}"></script>
@endpush
@endif
