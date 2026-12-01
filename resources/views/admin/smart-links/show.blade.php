@extends('layouts.admin')
@section('title', 'Smart Link '.$link->code)
@section('subtitle', 'Detalle y actividad del enlace')
@section('content')
<div class="page-intro"><div><h2>{{ $link->name }}</h2><p>{{ $link->organization->name }} @if($link->branch) · {{ $link->branch->name }} @endif</p></div><div class="actions"><x-admin.button :href="route('admin.smart-links.edit', $link)">Editar</x-admin.button><x-admin.button variant="secondary" :href="route('admin.smart-links.index')">Volver</x-admin.button></div></div>
<div class="stats-grid stats-grid-three"><x-admin.stat label="Total de visitas" :value="$visitCount" icon="link" :accent="true" /><x-admin.stat label="Visitas NFC" :value="$nfcVisitCount" icon="link" /><x-admin.stat label="Visitas QR" :value="$qrVisitCount" icon="link" /></div>
@include('admin.smart-links.statistics')
<div class="detail-grid" style="margin-top:22px">
    <div class="card"><h2>Información del enlace</h2><dl><dt>Código</dt><dd>{{ $link->code }}</dd><dt>Cliente</dt><dd>{{ $link->organization->name }}</dd><dt>Sucursal</dt><dd>{{ $link->branch?->name ?? '—' }}</dd><dt>Nombre</dt><dd>{{ $link->name }}</dd><dt>Tipo de destino</dt><dd>{{ $link->destination_type }}</dd><dt>URL de destino</dt><dd><a class="url" href="{{ $link->destination_url }}" target="_blank" rel="noopener noreferrer">{{ $link->destination_url }}</a></dd><dt>Estado</dt><dd><x-admin.badge :status="$link->is_active ? 'active' : 'inactive'" /></dd><dt>Última visita</dt><dd>{{ $lastVisit ?: '—' }}</dd></dl></div>
    <div class="card"><h2>URLs públicas</h2><p class="muted">Comparte el enlace adecuado para cada soporte.</p>@include('admin.smart-links.public-urls')</div>
</div>
<div class="section-heading"><h2>Últimas 20 visitas</h2><p>Actividad reciente registrada para este enlace.</p></div>
@if($visits->count())
<div class="card table-wrap desktop-table"><table><thead><tr><th>Fecha</th><th>Source</th><th>Referrer</th><th>User agent</th></tr></thead><tbody>@foreach($visits as $visit)<tr><td>{{ $visit->created_at }}</td><td>{{ $visit->source ?? '—' }}</td><td class="url">{{ $visit->referrer ?? '—' }}</td><td class="url">{{ $visit->user_agent ?? '—' }}</td></tr>@endforeach</tbody></table></div>
<div class="mobile-cards">@foreach($visits as $visit)<div class="record-card"><div class="record-top"><strong>{{ $visit->created_at }}</strong><span>{{ $visit->source ?? '—' }}</span></div><p class="record-meta url">{{ $visit->referrer ?? 'Sin referrer' }}</p><p class="record-meta url">{{ $visit->user_agent ?? 'Sin user agent' }}</p></div>@endforeach</div>
@else
<x-admin.empty-state title="Aún no hay visitas" description="Las visitas NFC y QR aparecerán aquí cuando se utilice el enlace." />
@endif
@endsection
