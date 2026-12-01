@extends('layouts.admin')
@section('title', $menu->name)
@section('subtitle', 'Contenido, modalidades y publicación del menú digital')
@section('styles')
<link rel="stylesheet" href="{{ asset('assets/admin/menu-editor.css') }}?v={{ filemtime(public_path('assets/admin/menu-editor.css')) }}">
@endsection
@section('content')
<header class="menu-editor-header"><div class="menu-editor-title"><h2>{{ $menu->name }}</h2><p>Menú digital · {{ $adminSelectedMode === 'visual' ? 'Menú visual' : 'Productos y categorías' }}@if($draftMediaVersion && $draftMediaVersion->mode !== $menu->display_mode) · borrador; el público conserva {{ in_array($menu->display_mode, ['images', 'pdf'], true) ? 'Menú visual' : 'Productos y categorías' }}@endif</p></div><span class="menu-published-pill">{{ $menu->is_active ? 'Publicado' : 'Inactivo' }}</span></header>
@can('operate')
<x-admin.public-link-actions
    :url="route('menus.public', $menu->slug)"
    :qr-url="route('admin.menus.share-qr', $menu)"
    :name="$menu->name"
    :actions="['qr']"
    qr-label="Ver QR"
    :compact="true"
    class="menu-quick-actions"
    role="group"
    aria-label="Acciones del menú">
    <a class="menu-quick-action" href="{{ route('admin.menus.edit', $menu) }}" aria-label="Configuración del menú {{ $menu->name }}">
        <x-admin.icon name="settings" size="22" /><span>Configuración</span>
    </a>
    <a class="menu-quick-action" href="{{ route('menus.public', $menu->slug) }}" target="_blank" rel="noopener noreferrer" aria-label="Ver menú público de {{ $menu->name }}">
        <x-admin.icon name="eye" size="22" /><span>Ver menú</span>
    </a>
</x-admin.public-link-actions>
@endcan
@if($adminSelectedMode === 'visual')
    @include('admin.menus.media-editor', ['showConfiguration' => false, 'initialPolicy' => $initialMediaPolicy])
@else
<section data-products-workspace>
<div class="section-heading"><h2>Categorías y productos</h2><p>Organiza el contenido visible en el menú público.</p></div>
@foreach($menu->categories as $category)
@cannot('operate')<p>{{ $category->description }} · Orden {{ $category->sort_order }}</p>@endcannot
<div class="card">
    <div class="record-top"><h3>{{ $category->name }}</h3><x-admin.badge :status="$category->is_active ? 'active' : 'inactive'" /></div>
    @can('operate')<form method="POST" action="{{ route('admin.menus.categories.update', [$menu, $category]) }}">
@formStart(hash('sha256', (route('admin.menus.categories.update', [$menu, $category])).'|resources/views/admin/menus/show.blade.php:0'))
<p class="form-required-note">* Campos obligatorios. Los demás son opcionales.</p>
@csrf @method('PUT')
        <div class="grid"><div><label for="category-name-{{ $category->id }}">Categoría *</label><input id="category-name-{{ $category->id }}" name="name" value="{{ $formState->old('name', ($category->name)) }}" required @fieldAttributes('name', true)>@fieldError('name')</div><div><label for="category-order-{{ $category->id }}">Orden *</label><input id="category-order-{{ $category->id }}" name="sort_order" type="number" value="{{ $formState->old('sort_order', ($category->sort_order)) }}" required @fieldAttributes('sort_order', true)>@fieldError('sort_order')</div><div><x-admin.switch :required="true" :form-state="$formState" name="is_active" label="Estado" id="category-active-{{ $category->id }}" :checked="$category->is_active" on="Activa" off="Inactiva" /></div></div>
        <label for="category-description-{{ $category->id }}">Descripción</label><textarea id="category-description-{{ $category->id }}" name="description" @fieldAttributes('description', true)>{{ $formState->old('description', ($category->description)) }}</textarea>@fieldError('description')<p><button type="submit">Guardar categoría</button></p>
    </form>@endcan
    @can('operate')<form method="POST" action="{{ route('admin.menus.categories.toggle', [$menu, $category]) }}" data-confirm="{{ $category->is_active ? '¿Desactivar esta categoría?' : '' }}">
@formStart(hash('sha256', (route('admin.menus.categories.toggle', [$menu, $category])).'|resources/views/admin/menus/show.blade.php:1'))
@csrf<button class="copy-button" type="submit">{{ $category->is_active ? 'Desactivar categoría' : 'Activar categoría' }}</button></form>@endcan
    <div class="section-heading"><h2>Productos</h2><p>{{ $category->items->count() }} en esta categoría</p></div>
    @foreach($category->items as $item)
        <div class="card item-card"><div class="record-top"><h4>{{ $item->name }}</h4><x-admin.badge :status="$item->is_active ? 'active' : 'inactive'" /></div>@include('admin.menus.item-form', ['item' => $item])@can('operate')<form method="POST" action="{{ route('admin.menus.items.toggle', [$menu, $category, $item]) }}" data-confirm="{{ $item->is_active ? '¿Desactivar este producto?' : '' }}">
@formStart(hash('sha256', (route('admin.menus.items.toggle', [$menu, $category, $item])).'|resources/views/admin/menus/show.blade.php:2'))
@csrf<button class="copy-button" type="submit">{{ $item->is_active ? 'Desactivar producto' : 'Activar producto' }}</button></form>@endcan</div>
    @endforeach
    @if($category->items->isEmpty())<x-admin.empty-state title="Sin productos" description="Agrega el primer producto de esta categoría." />@endif
    @can('operate')<h4>Agregar producto</h4>@include('admin.menus.item-form', ['item' => null])@endcan
</div>
@endforeach
@if($menu->categories->isEmpty())<x-admin.empty-state title="Aún no hay categorías" description="Agrega una categoría para empezar a organizar el menú." />@endif
@can('operate')<div class="section-heading"><h2>Agregar categoría</h2></div>@endcan
@can('operate')<form class="card" method="POST" action="{{ route('admin.menus.categories.store', $menu) }}">
@formStart(hash('sha256', (route('admin.menus.categories.store', $menu)).'|resources/views/admin/menus/show.blade.php:3'))
<p class="form-required-note">* Campos obligatorios. Los demás son opcionales.</p>
@csrf
    <div class="grid"><div><label for="category-name">Nombre *</label><input id="category-name" name="name" required value="{{ $formState->old('name') }}" @fieldAttributes('name', true)>@fieldError('name')</div><div><label for="category-order">Orden *</label><input id="category-order" name="sort_order" type="number" value="{{ $formState->old('sort_order', '0') }}" required @fieldAttributes('sort_order', true)>@fieldError('sort_order')</div><div><x-admin.switch :required="true" :form-state="$formState" name="is_active" label="Estado" :checked="true" id="category-active" on="Activa" off="Inactiva" /></div></div>
    <label for="category-description">Descripción</label><textarea id="category-description" name="description" @fieldAttributes('description', true)>{{ $formState->old('description', '') }}</textarea>@fieldError('description')<p><button type="submit">Agregar categoría</button></p>
</form>@endcan
 </section>
@endif
@endsection
