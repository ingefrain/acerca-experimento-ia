@extends('layouts.admin')
@section('title', 'Confirmar asociación')
@section('styles')<link rel="stylesheet" href="{{ asset('assets/admin/cards.css').'?v='.filemtime(public_path('assets/admin/cards.css')) }}">@endsection
@section('content')
<div data-card-panel class="cards-panel-content">
<section><h2>{{ $card->target_type ? 'Confirmar corrección' : 'Confirmar asignación' }} · {{ $card->folio }}</h2>
@if($card->target_type)<p>Destino anterior: <strong>{{ $card->target_type === 'external' ? parse_url($card->destination_url, PHP_URL_HOST) : $card->organization?->name }}</strong> · {{ $current['service'] ?? 'Servicio no disponible' }} · {{ $current['url'] ?? '' }}.</p><p>Las personas que escaneen esta tarjeta o su QR llegarán al nuevo destino.</p>@endif
@if($target['type'] === 'external')<p>Nuevo destino: <strong>{{ $target['service'] }}</strong></p>@else<p>Cliente identificado: <strong>{{ $target['client'] }}</strong></p><p>Servicio: {{ $target['service'] }}</p>@endif<p>Dominio: <strong>{{ parse_url($target['url'], PHP_URL_HOST) }}</strong></p><p>{{ $target['url'] }}</p>
<form class="cards-form" data-card-flow method="POST" action="{{ route('admin.cards.assign',$card) }}">@csrf<input type="hidden" name="revision" value="{{ $card->revision }}"><input type="hidden" name="destination" value="{{ $target['url'] }}"><label class="check"><input type="checkbox" name="confirm" value="1" required> Confirmo esta asociación</label><div class="cards-actions"><button class="cards-button" style="background:{{ $card->target_type ? '#B91C1C' : '#7C3AED' }};color:#fff">{{ $card->target_type ? 'Confirmar corrección' : 'Confirmar asignación' }}</button><a class="cards-button secondary" data-card-open href="{{ route('admin.cards.show',$card) }}">Cancelar</a></div></form></section>
</div>
@endsection
