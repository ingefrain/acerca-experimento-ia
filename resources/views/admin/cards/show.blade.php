@extends('layouts.admin')
@section('title', 'Tarjeta '.$card->folio)
@section('styles')<link rel="stylesheet" href="{{ asset('assets/admin/cards.css').'?v='.filemtime(public_path('assets/admin/cards.css')) }}">@endsection
@section('content')
<div data-card-panel class="cards-panel-content">
@include('admin.agenda.errors')
<section class="cards-detail">
<div class="cards-detail-heading"><span class="cards-eyebrow">{{ $card->target_type ? 'CORREGIR TARJETA' : 'ASIGNAR TARJETA' }}</span><span class="cards-badge {{ $card->target_type ? 'assigned' : 'free' }}">{{ $card->target_type ? 'Asignada' : 'Libre' }}</span></div>
<h2 class="cards-detail-folio">{{ $card->folio }}</h2>
<p class="cards-detail-meta">Lote: {{ $card->batch->name }}<br>Vendedor: {{ $card->batch->seller->name }}</p>
@if($card->target_type)@if($card->target_type === 'external')<p>Dominio: <strong>{{ parse_url($card->destination_url, PHP_URL_HOST) }}</strong></p>@else<p>Cliente actual: <strong>{{ $card->organization?->name }}</strong></p>@endif<p>{{ $current ? $current['service'].' · '.$current['url'] : 'El destino actual no está disponible.' }}</p>@endif
<p class="cards-permanent">Enlace permanente NFC / QR: <a href="{{ route('cards.public',$card->code) }}" target="_blank" rel="noopener">{{ route('cards.public',$card->code) }}</a></p>
<form class="cards-form" data-card-flow method="POST" action="{{ route('admin.cards.preview',$card) }}">@csrf<input type="hidden" name="revision" value="{{ $card->revision }}"><label for="destination">Enlace de destino</label><input id="destination" name="destination" type="url" maxlength="2048" value="{{ old('destination',$current['url']??'') }}" required><p class="muted">Pega un enlace público de este sitio o un enlace externo, por ejemplo a reseñas de Google.</p><button class="cards-button" style="background:{{ $card->target_type ? '#B91C1C' : '#7C3AED' }};color:#fff">Revisar destino</button></form>
<div class="cards-identity-card" aria-label="Vista de la tarjeta imprimible">
    <img class="cards-brand-logo" src="{{ asset('assets/brand/logo-acerca.png') }}" alt="ACERCA">
    <span class="cards-identity-label">FOLIO DE ESTA TARJETA</span>
    <strong class="cards-identity-folio">{{ $card->folio }}</strong>
    <p class="cards-identity-copy">Conserva este folio para identificar y asignar la tarjeta.</p>
    <a class="cards-button secondary cards-download-qr" href="{{ route('admin.cards.qr',$card) }}">Descargar QR</a>
    <div class="cards-identity-qr"><img src="{{ route('admin.cards.qr',$card) }}" alt="Código QR de {{ $card->folio }}"></div>
</div>
</section>
<a href="{{ route('admin.cards.index') }}">Volver a Tarjetas</a>
</div>
@endsection
