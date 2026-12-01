@extends('layouts.admin')
@section('title', 'Menús')
@section('subtitle', 'Cartas digitales de tus negocios')
@section('styles')
<link rel="stylesheet" href="{{ asset('assets/admin/menu-editor.css') }}?v={{ filemtime(public_path('assets/admin/menu-editor.css')) }}">
@endsection
@section('content')
<div class="page-intro">
    <div><h2>Menús digitales</h2><p>Consulta y administra las cartas de tus negocios.</p></div>
    @if($canCreateMenu)<x-admin.button :href="route('admin.menus.create')"><x-admin.icon name="plus" :size="17" /> Crear otro menú</x-admin.button>@endif
</div>

@if($menus->count())
<div class="menu-list-cards">
    @foreach($menus as $menu)
        @php
            $coverUrl = null;
            $coverAlt = 'Portada de '.$menu->name;
            $publishedPage = in_array($menu->display_mode, ['images', 'pdf'], true) ? $menu->publishedMediaVersion?->pages->sortBy('sort_order')->first() : null;
            if (in_array($menu->display_mode, ['images', 'pdf'], true) && $publishedPage && \Illuminate\Support\Facades\Storage::disk('local')->exists($publishedPage->image_path)) {
                $coverUrl = route('admin.menus.media.preview-image', [$menu, $menu->publishedMediaVersion, $publishedPage]);
            } elseif ($menu->display_mode === 'pdf' && $menu->publishedMediaVersion?->pdf_thumbnail_path) {
                $coverUrl = route('admin.menus.media.thumbnail', [$menu, $menu->publishedMediaVersion]);
            } elseif ($menu->display_mode === 'products') {
                foreach ($menu->categories as $category) {
                    $photo = $category->items->first(fn ($item) => $item->image_path && \Illuminate\Support\Facades\Storage::disk('public')->exists($item->image_path));
                    if ($photo) { $coverUrl = asset('storage/'.$photo->image_path); $coverAlt = 'Fotografía de '.$photo->name; break; }
                }
            }
            $modeLabel = ['images' => 'Menú visual', 'pdf' => 'Menú visual', 'products' => 'Productos y categorías'][$menu->display_mode] ?? 'Productos y categorías';
        @endphp
        <article class="menu-list-card">
            <a class="menu-list-cover" href="{{ route('admin.menus.show', $menu) }}" aria-label="Abrir {{ $menu->name }}">
                @if($coverUrl)<img src="{{ $coverUrl }}" alt="{{ $coverAlt }}" loading="lazy">
                @elseif(in_array($menu->display_mode, ['pdf', 'images'], true))<span class="menu-list-placeholder"><x-admin.icon name="layers" size="34" />Sin páginas visuales</span>
                @else<span class="menu-list-placeholder"><x-admin.icon name="menu" size="34" />Sin fotografía</span>@endif
            </a>
            <div class="menu-list-card-content">
                <div class="menu-list-card-title"><h3>{{ $menu->name }}</h3><x-admin.badge :status="$menu->is_active ? 'active' : 'inactive'" /></div>
                <p>{{ $menu->organization->name }}@if($menu->branch) · {{ $menu->branch->name }}@endif</p>
                <span class="menu-mode-badge">{{ $modeLabel }}</span>
                <div class="menu-list-card-actions"><x-admin.button :href="route('admin.menus.show', $menu)">Abrir menú</x-admin.button></div>
            </div>
        </article>
    @endforeach
</div>
{{ $menus->links() }}
@else
    <x-admin.empty-state title="No hay menús disponibles" description="La organización no tiene menús y este usuario no puede crear uno con el acceso actual." />
@endif
@endsection
