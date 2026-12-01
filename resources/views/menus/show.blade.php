@extends('layouts.public')
@php
    $seoTitle = $menu->name.' | '.$menu->organization->name;
    $seoDescription = $menu->description ?: 'Consulta el menú digital de '.$menu->organization->name.'.';
@endphp
@section('styles')
    @if($menu->display_mode === 'products')
    <style>
        * { box-sizing:border-box; } body { margin:0; background:#f5f3f8; color:#111; font:16px/1.5 system-ui,-apple-system,Segoe UI,sans-serif; }
        .shell { max-width:760px; min-height:100vh; margin:auto; background:#fff; box-shadow:0 8px 45px #1a10230e; }
        header { padding:2rem 1.25rem; background:#111; color:#fff; }
        .brand { font-size:.8rem; font-weight:900; letter-spacing:.13em; color:#00B4FF; }
        h1 { font-size:clamp(2.2rem,7vw,3.3rem); line-height:1.1; letter-spacing:-.04em; margin:.9rem 0 .5rem; }
        header p { color:#e1dce8; margin:0; max-width:580px; }
        main { padding:1.5rem 1.25rem 2rem; } section { margin:0 0 2.3rem; }
        h2 { margin:0; font-size:1.45rem; letter-spacing:-.02em; } .category-description { color:#555; margin:.35rem 0 1rem; }
        .underline { width:40px; height:4px; margin:.55rem 0 1.3rem; border-radius:5px; background:#7A3CFF; }
        .item { display:flex; align-items:flex-start; gap:1rem; padding:1rem 0; border-top:1px solid #eeeaf1; }
        .item:first-of-type { border-top:0; } .item img { width:86px; height:86px; flex:none; object-fit:cover; border-radius:10px; }
        .item-body { min-width:0; flex:1; } .item h3 { margin:0; font-size:1.05rem; } .item p { margin:.3rem 0 0; color:#555; font-size:.92rem; }
        .price { flex:none; white-space:nowrap; font-weight:800; } footer { padding:1.5rem; text-align:center; color:#666; font-size:.85rem; } footer a { color:#111; font-weight:800; text-decoration:none; }
        @media(max-width:480px) { .item { flex-wrap:wrap; } .price { margin-left:auto; } .item img { width:72px; height:72px; } }
    </style>
    @else
    <style>
        html, body { margin:0; min-height:100%; background:#fff; }
        .menu-media-pages { width:100%; max-width:460px; margin:0 auto; line-height:0; background:#fff; }
        .menu-media-pages img { display:block; width:100%; height:auto; margin:0; padding:0; border:0; box-shadow:none; background:transparent; }
        .menu-pdf-shell { width:100%; max-width:460px; margin:0 auto; background:#fff; line-height:0; overflow:hidden; }
        .menu-pdf-pages { width:100%; overflow:auto; line-height:0; }
        .menu-pdf-page { position:relative; width:100%; min-height:40vh; aspect-ratio:0.72; background:#f6f6f6; overflow:hidden; }
        .menu-pdf-page canvas { display:block; }
        .menu-pdf-controls { position:sticky; top:0; z-index:2; display:flex; justify-content:flex-end; gap:.4rem; padding:.45rem .6rem; line-height:1; background:#fff; border-bottom:1px solid #eee; }
        .menu-pdf-controls button { min-width:42px; min-height:38px; border:1px solid #ddd; border-radius:6px; background:#fff; font:600 1rem system-ui,sans-serif; }
        .menu-pdf-status { padding:1rem; color:#555; line-height:1.4; font:14px/1.4 system-ui,sans-serif; }
        .menu-empty-state { min-height:45vh; display:grid; place-items:center; margin:0; padding:2rem 1.25rem; color:#475569; text-align:center; line-height:1.5; font:500 1rem/1.5 system-ui,-apple-system,Segoe UI,sans-serif; }
        @media(min-width:461px) { .menu-media-pages,.menu-pdf-shell { border-inline:1px solid #eee; } }
    </style>
    @if($menu->display_mode === 'pdf' && ! $menu->publishedMediaVersion?->hasPdfDerivatives())
    @push('scripts')<script type="module" src="{{ asset('assets/public/menu-pdf.js') }}"></script>@endpush
    @endif
    @endif
@endsection
@section('content')
@if($menu->display_mode === 'images')
    @include('menus._media-content', ['menu' => $menu, 'version' => $menu->publishedMediaVersion])
@elseif($menu->display_mode === 'pdf')
    @include('menus._media-content', ['menu' => $menu, 'version' => $menu->publishedMediaVersion])
@else
<div class="shell"><header><span class="brand">ACERCA · MENÚ DIGITAL</span><h1>{{ $menu->name }}</h1>@if($menu->description)<p>{{ $menu->description }}</p>@endif</header>
<main>
@foreach($menu->categories as $category)
    <section><h2>{{ $category->name }}</h2><div class="underline" aria-hidden="true"></div>@if($category->description)<p class="category-description">{{ $category->description }}</p>@endif
    @foreach($category->items as $item)
        <article class="item">@if($item->image_path)<img src="{{ asset('storage/'.$item->image_path) }}" alt="{{ $item->name }}" loading="lazy"><div class="item-body"><h3>{{ $item->name }}</h3>@if($item->description)<p>{{ $item->description }}</p>@endif</div>@else<div class="item-body"><h3>{{ $item->name }}</h3>@if($item->description)<p>{{ $item->description }}</p>@endif</div>@endif @if($item->price !== null)<span class="price">${{ number_format((float) $item->price, 2) }}</span>@endif</article>
    @endforeach
    </section>
@endforeach
</main><footer>Una experiencia de <a href="{{ route('landing') }}">ACERCA</a></footer></div>
@endif
@endsection
