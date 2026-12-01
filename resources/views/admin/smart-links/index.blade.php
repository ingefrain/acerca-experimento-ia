@extends('layouts.admin')
@section('title', 'Smart Links')
@section('subtitle', 'Gestiona tarjetas NFC y códigos QR')
@section('content')
<div class="page-intro"><div><h2>Todos tus enlaces</h2><p>Revisa su actividad y administra cada destino.</p></div><x-admin.button :href="route('admin.smart-links.create')"><x-admin.icon name="plus" :size="17" /> Nuevo Smart Link</x-admin.button></div>
<x-admin.filter-panel action="{{ route('admin.smart-links.index') }}">


        <div><label for="filter-code">Código</label><input id="filter-code" name="code" value="{{ request('code') }}" placeholder="Ej. A0001"></div>
        <div><label for="filter-name">Nombre</label><input id="filter-name" name="name" value="{{ request('name') }}" placeholder="Buscar por nombre"></div>
        <div><label for="filter-organization">Organización</label><select id="filter-organization" name="organization_id"><option value="">Todas</option>@foreach($organizations as $organization)<option value="{{ $organization->id }}" @selected(request('organization_id') == $organization->id)>{{ $organization->name }}</option>@endforeach</select></div>
        <div><label for="filter-active">Estado</label><select id="filter-active" name="is_active"><option value="">Todos</option><option value="1" @selected(request('is_active') === '1')>Activo</option><option value="0" @selected(request('is_active') === '0')>Inactivo</option></select></div>
    <div class="actions filter-actions"><x-admin.button type="submit"><x-admin.icon name="filter" :size="16" /> Filtrar</x-admin.button><x-admin.button variant="ghost" :href="route('admin.smart-links.index')">Limpiar</x-admin.button></div>
</x-admin.filter-panel>
@if($links->count())
<div class="card table-wrap desktop-table smart-links-table"><table><thead><tr><th>Enlace</th><th>Organización</th><th>Visitas</th><th>Estado</th><th>Acciones</th></tr></thead><tbody>
@foreach($links as $link)
<tr>
    <td><a class="smart-code" href="{{ route('admin.smart-links.show', $link) }}">{{ $link->code }}</a><div class="table-primary">{{ $link->name }}</div></td>
    <td>{{ $link->organization->name }}<span class="table-secondary">{{ $link->branch?->name ?? 'Sin sucursal' }}</span></td>
    <td><strong>{{ $link->analytics_events_count }}</strong> <span class="muted">total</span><span class="visit-breakdown"><span>NFC {{ $link->nfc_visits_count }}</span><span>QR {{ $link->qr_visits_count }}</span></span><span class="table-secondary">Última: {{ $link->analytics_events_max_created_at ?: 'Sin visitas' }}</span></td>
    <td>@include('admin.smart-links.state')</td>
    <td><div class="table-actions"><x-admin.button variant="secondary" class="btn-sm" :href="route('admin.smart-links.show', $link)">Ver</x-admin.button><x-admin.button variant="ghost" class="btn-sm" :href="route('admin.smart-links.edit', $link)" :aria-label="'Editar '.$link->code"><x-admin.icon name="edit" :size="16" /><span class="sr-only">Editar</span></x-admin.button>@include('admin.smart-links.actions')</div></td>
</tr>
@endforeach
</tbody></table></div>
<div class="mobile-cards smart-link-cards">
@foreach($links as $link)
<article class="record-card">
    <div class="record-top"><div><a class="smart-code" href="{{ route('admin.smart-links.show', $link) }}">{{ $link->code }}</a><div class="record-title">{{ $link->name }}</div></div>@include('admin.smart-links.state')</div>
    <p class="record-meta">{{ $link->organization->name }} @if($link->branch) · {{ $link->branch->name }} @endif</p>
    <div class="record-stats"><div><strong>{{ $link->analytics_events_count }}</strong><span>Visitas</span></div><div><strong>{{ $link->nfc_visits_count }}</strong><span>NFC</span></div><div><strong>{{ $link->qr_visits_count }}</strong><span>QR</span></div></div>
    <p class="record-meta">Última visita: {{ $link->analytics_events_max_created_at ?: 'Sin visitas' }}</p>
    <div class="record-actions"><x-admin.button variant="secondary" :href="route('admin.smart-links.show', $link)">Ver enlace</x-admin.button><x-admin.button variant="ghost" :href="route('admin.smart-links.edit', $link)">Editar</x-admin.button>@include('admin.smart-links.actions')</div>
</article>
@endforeach
</div>
{{ $links->links() }}
@else
<x-admin.empty-state title="No hay Smart Links todavía" description="Crea tu primer Smart Link para conectar un NFC o QR." :href="route('admin.smart-links.create')" action="Crear Smart Link" />
@endif
@endsection
