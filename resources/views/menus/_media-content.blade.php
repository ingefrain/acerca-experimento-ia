@if($version?->mode === 'images' || $version?->hasPdfDerivatives())
<main class="menu-media-pages" aria-label="{{ $menu->name }}">
    @if($version->pages->isEmpty())
        <p class="menu-empty-state" role="status">Este menú no tiene contenido disponible por el momento</p>
    @else
        @foreach($version->pages as $index => $page)
            @php($imageUrl = route('menus.media.image', [$menu->slug, $page]).'?v='.substr(sha1($page->image_path), 0, 16))
            <img src="{{ $imageUrl }}" alt="{{ $menu->name }} · Página {{ $index + 1 }}" width="{{ $page->width }}" height="{{ $page->height }}" @if($index > 0) loading="lazy" @else fetchpriority="high" @endif decoding="async">
        @endforeach
    @endif
</main>
@elseif($version?->mode === 'pdf')
<section class="menu-pdf-shell" data-menu-pdf data-pdf-url="{{ route('menus.media.pdf', $menu->slug).'?v='.substr(sha1($version->pdf_path), 0, 16) }}" aria-label="{{ $menu->name }} PDF">
    <div class="menu-pdf-controls" aria-label="Controles de zoom">
        <button type="button" data-zoom-out aria-label="Reducir zoom">−</button><button type="button" data-zoom-reset aria-label="Restablecer zoom">100 %</button><button type="button" data-zoom-in aria-label="Aumentar zoom">+</button>
    </div>
    <div class="menu-pdf-status" data-pdf-status role="status" aria-live="polite">Cargando menú…</div>
    <div class="menu-pdf-pages" data-pdf-pages></div>
</section>
@endif
