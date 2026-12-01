@extends('layouts.public')
@php
    $seoTitle = 'Contenido temporalmente no disponible | ACERCA';
    $seoDescription = 'Este contenido no está disponible temporalmente.';
@endphp
@section('styles')
<style>
    * { box-sizing:border-box; }
    body { margin:0; background:#f5f3f8; color:#111; font:16px/1.5 system-ui,-apple-system,Segoe UI,sans-serif; }
    .unavailable-shell { min-height:100vh; display:grid; place-items:center; padding:1.5rem; }
    .unavailable-card { width:min(100%,520px); padding:2.25rem; border:1px solid #e7e2ed; border-radius:18px; background:#fff; box-shadow:0 12px 45px #1a102312; text-align:center; }
    .unavailable-brand { color:#7a3cff; font-size:.8rem; font-weight:900; letter-spacing:.14em; }
    h1 { margin:1rem 0 .65rem; font-size:clamp(1.8rem,7vw,2.7rem); line-height:1.1; letter-spacing:-.04em; }
    p { margin:0; color:#555; }
</style>
@endsection
@section('content')
<main class="unavailable-shell"><section class="unavailable-card"><span class="unavailable-brand">ACERCA</span><h1>Temporalmente no disponible</h1><p>{{ $message }}</p></section></main>
@endsection
