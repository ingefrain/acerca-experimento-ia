@extends('layouts.public')
@php
    $seoTitle = $microsite->title.' | '.$microsite->organization->name;
    $seoDescription = $microsite->description ?: 'Conoce '.$microsite->organization->name.' y sus enlaces de contacto.';
    $seoImage = $microsite->logo_path ? asset('storage/'.$microsite->logo_path) : asset('assets/brand/logo-acerca-opengraph.jpg');
    $primary = preg_match('/^#[0-9a-fA-F]{6}$/', $microsite->primary_color ?? '') ? $microsite->primary_color : '#7A3CFF';
    $secondary = preg_match('/^#[0-9a-fA-F]{6}$/', $microsite->secondary_color ?? '') ? $microsite->secondary_color : '#00B4FF';
@endphp
@section('styles')
    <style>
        :root { --primary: {{ $primary }}; --secondary: {{ $secondary }}; }
        * { box-sizing:border-box; } body { margin:0; background:#f3f2f7; color:#111; font:16px/1.5 system-ui,-apple-system,Segoe UI,sans-serif; }
        .shell { max-width:620px; min-height:100vh; margin:auto; background:#fff; box-shadow:0 10px 45px #17102414; }
        .cover { height:210px; overflow:hidden; background:linear-gradient(125deg,var(--primary),var(--secondary)); }
        .cover img { display:block; width:100%; height:100%; object-fit:cover; }
        header { position:relative; padding:1.5rem 1.5rem 2rem; text-align:center; background:#fff; }
        .brand { display:block; text-align:left; font-weight:900; letter-spacing:.1em; font-size:.8rem; color:#111; }
        .mark { width:88px; height:88px; border:4px solid #fff; border-radius:24px; background:#f7f5fc; margin:1.3rem auto 1rem; display:grid; place-items:center; font-size:2rem; font-weight:900; color:#111; box-shadow:0 5px 22px #0002; overflow:hidden; }
        .has-cover .mark { margin-top:-3.4rem; position:relative; } .mark img { width:100%; height:100%; object-fit:contain; }
        h1 { font-size:clamp(2.2rem,8vw,3.2rem); letter-spacing:-.05em; line-height:1.1; margin:.4rem 0; color:#111; }
        header p { margin:.8rem auto 0; max-width:480px; color:#454545; white-space:pre-line; }
        .accent { width:48px; height:4px; margin:1.3rem auto 0; border-radius:5px; background:var(--primary); }
        main { padding:0 1.5rem 1.5rem; } .links { display:grid; gap:.85rem; }
        .link { display:flex; align-items:center; gap:1rem; padding:1rem 1.1rem; min-height:64px; border-radius:13px; border:1px solid #e4e1ea; color:#111; font-weight:750; text-decoration:none; overflow-wrap:anywhere; background:#fff; box-shadow:0 3px 12px #00000008; }
        .link:first-child { border-left:5px solid var(--primary); } .link:hover,.link:focus-visible { outline:2px solid var(--secondary); outline-offset:2px; }
        .link-icon { flex:none; display:grid; place-items:center; width:34px; height:34px; border-radius:9px; background:#f5f4f8; color:#111; }
        .link-icon svg { width:20px; height:20px; } .link-label { flex:1; } .arrow { flex:none; font-size:1.2rem; }
        footer { text-align:center; padding:2rem 1rem; color:#555; font-size:.85rem; } footer a { color:#111; font-weight:800; text-decoration:none; }
        @media (max-width:500px) { .cover { height:170px; } main { padding:0 1rem 1rem; } }
    </style>
@endsection
@section('content')
<div class="shell @if($microsite->cover_path) has-cover @endif">
    @if($microsite->cover_path)<div class="cover"><img src="{{ asset('storage/'.$microsite->cover_path) }}" alt="Portada de {{ $microsite->title }}"></div>@endif
    <header><span class="brand">ACERCA</span><div class="mark">@if($microsite->logo_path)<img src="{{ asset('storage/'.$microsite->logo_path) }}" alt="Logo de {{ $microsite->title }}">@else<span aria-hidden="true">{{ mb_substr($microsite->title, 0, 1) }}</span>@endif</div><h1>{{ $microsite->title }}</h1>@if($microsite->description)<p>{{ $microsite->description }}</p>@endif<div class="accent" aria-hidden="true"></div></header>
    <main><div class="links">
    @foreach($microsite->links as $link)
        <a class="link" data-link-type="{{ $link->type }}" href="{{ $link->url }}" target="_blank" rel="noopener noreferrer"><span class="link-icon" aria-hidden="true">@include('microsites.icon', ['type' => $link->type])</span><span class="link-label">{{ $link->label }}</span><span class="arrow" aria-hidden="true">↗</span></a>
    @endforeach
    </div></main><footer>Una experiencia de <a href="{{ route('landing') }}">ACERCA</a></footer>
</div>
@endsection
