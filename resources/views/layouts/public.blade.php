@php
    $seo = app(\App\Services\PublicSeo::class)->metadata(request(), array_filter([
        'title' => $seoTitle ?? null, 'description' => $seoDescription ?? null,
        'image' => $seoImage ?? null, 'type' => $seoType ?? null,
    ], fn ($value) => $value !== null));
    $seoTitle = $seo['title'];
    $seoDescription = $seo['description'];
    $seoUrl = $seo['url'];
    $seoImage = $seo['image'];
    $seoType = $seo['type'];
@endphp
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $seoTitle }}</title>
    <meta name="description" content="{{ $seoDescription }}">
    @if($seo['canonical'])<link rel="canonical" href="{{ $seoUrl }}">@endif
    <link rel="image_src" href="{{ $seoImage }}">
    <link rel="icon" href="{{ asset('assets/brand/favicon.ico') }}" type="image/x-icon">
    <meta property="og:type" content="{{ $seoType }}">
    <meta property="og:title" content="{{ $seoTitle }}">
    <meta property="og:description" content="{{ $seoDescription }}">
    <meta property="og:url" content="{{ $seoUrl }}">
    <meta property="og:image" content="{{ $seoImage }}">
    <meta itemprop="name" content="{{ $seoTitle }}">
    <meta itemprop="description" content="{{ $seoDescription }}">
    <meta itemprop="url" content="{{ $seoUrl }}">
    <meta itemprop="thumbnailUrl" content="{{ $seoImage }}">
    <meta itemprop="image" content="{{ $seoImage }}">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="{{ $seoTitle }}">
    <meta name="twitter:description" content="{{ $seoDescription }}">
    <meta name="twitter:url" content="{{ $seoUrl }}">
    <meta name="twitter:image" content="{{ $seoImage }}">
    @if($seo['graph'])
    <script type="application/ld+json">{!! json_encode(['@context' => 'https://schema.org', '@graph' => $seo['graph']], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR) !!}</script>
    @endif
    <link rel="stylesheet" href="{{ asset('assets/legal/legal.css') }}">
    @yield('styles')
<link rel="stylesheet" href="{{ asset('assets/forms/forms.css') }}?v={{ filemtime(public_path('assets/forms/forms.css')) }}">
</head>
<body class="public-shell">
    <div class="public-content">@yield('content')</div>
    <x-legal-links :organization="$organization ?? ($microsite->organization ?? ($menu->organization ?? null))" />
<script src="{{ asset('assets/forms/forms.js') }}?v={{ filemtime(public_path('assets/forms/forms.js')) }}" defer></script>
@stack('scripts')
</body>
</html>
