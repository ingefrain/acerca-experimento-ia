@extends('layouts.public')
@php
    $seoTitle = 'Café Acerca | Demo ACERCA';
    $seoDescription = 'Café, conversación y buenos momentos. Explora una experiencia de demostración ACERCA.';
@endphp
@section('styles')
    <style>
        * { box-sizing:border-box; } body { margin:0; background:#f7f3ee; color:#111; font:16px/1.5 system-ui,-apple-system,Segoe UI,sans-serif; }
        .shell { max-width:600px; min-height:100vh; margin:auto; background:#fff; box-shadow:0 0 45px #1d133015; }
        .hero { background:radial-gradient(circle at 85% 0,#00B4FF77,transparent 38%),linear-gradient(150deg,#281348,#111); color:#fff; padding:1.5rem 1.5rem 3rem; border-radius:0 0 32px 32px; }
        .top { display:flex; justify-content:space-between; gap:1rem; align-items:center; } .top a { color:#fff; text-decoration:none; font-size:.85rem; } .mark { font-weight:900; letter-spacing:.08em; }
        .cup { display:grid; place-items:center; margin:2.5rem auto 1.5rem; width:90px; height:90px; border-radius:26px; background:#7A3CFF; font-size:3rem; box-shadow:0 12px 30px #0006; }
        h1 { font-size:clamp(2.4rem,8vw,3.4rem); letter-spacing:-.05em; line-height:1.1; text-align:center; margin:.5rem 0; } .hero p { color:#e9ddff; text-align:center; font-size:1.1rem; margin:.7rem 0; }
        main { padding:1.6rem; } .notice { font-size:.83rem; color:#555; text-align:center; margin:0 0 1.5rem; }
        .links { display:grid; gap:.8rem; } .link { display:flex; justify-content:space-between; align-items:center; border:1px solid #e7e1ef; border-radius:12px; padding:1rem 1.15rem; text-decoration:none; color:#111; font-weight:750; background:#fff; }
        .link:first-child { background:#7A3CFF; border-color:#7A3CFF; color:#fff; } .link span:last-child { font-size:1.2rem; color:#00B4FF; }
        .link:hover { border-color:#7A3CFF; } footer { text-align:center; padding:1rem 1.5rem 2.5rem; color:#666; font-size:.85rem; } footer a { color:#6730df; }
    </style>
@endsection
@section('content')
<div class="shell">
    <div class="hero"><div class="top"><span class="mark">ACERCA · DEMO</span><a href="{{ route('landing') }}">← Inicio</a></div><div class="cup" aria-hidden="true">☕</div><h1>Café Acerca</h1><p>Café, conversación y buenos momentos</p></div>
    <main><p class="notice">Esta es una experiencia de demostración. Algunos enlaces muestran ejemplos externos.</p><div class="links">
        <a class="link" href="#menu-demo"><span>Ver menú <small>(demo)</small></span><span>↗</span></a>
        <a class="link" href="#whatsapp-demo"><span>WhatsApp <small>(demo)</small></span><span>↗</span></a>
        <a class="link" href="https://www.instagram.com/" target="_blank" rel="noopener noreferrer"><span>Instagram <small>(demo)</small></span><span>↗</span></a>
        <a class="link" href="https://www.google.com/maps/search/cafeter%C3%ADa/" target="_blank" rel="noopener noreferrer"><span>Cómo llegar <small>(demo)</small></span><span>↗</span></a>
        <a class="link" href="{{ url('/t/A0001') }}?s=qr"><span>Déjanos una reseña <small>(demo)</small></span><span>↗</span></a>
    </div><p id="menu-demo" class="notice">Menú de demostración: próximamente.</p><p id="whatsapp-demo" class="notice">Contacto por WhatsApp de demostración: próximamente.</p></main>
    <footer>Una experiencia demo de <a href="{{ route('landing') }}">ACERCA</a></footer>
</div>
@endsection
