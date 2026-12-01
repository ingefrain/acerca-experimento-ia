@extends('layouts.admin')
@section('title', 'Leads')
@section('subtitle', 'Solicitudes recibidas desde ACERCA')
@section('content')
<div class="page-intro"><div><h2>Solicitudes de contacto</h2><p>Revisa y da seguimiento a las personas interesadas.</p></div>@can('internal')<x-admin.public-link-actions :url="route('landing').'#contacto'" :qr-url="route('admin.leads.public-qr')" name="Contacto ACERCA" />@endcan</div>
@if($privacyMissing)
<x-admin.alert variant="warning">Configura tu aviso de privacidad para habilitar los formularios de solicitud de información de tu negocio.
@if($canConfigurePrivacy)<a href="{{ route('admin.organization-privacy.index', $privacyOrganization) }}">Configurar privacidad</a>@endif
</x-admin.alert>
@endif
<x-admin.filter-panel action="{{ route('admin.leads.index') }}">
    <div><label for="q">Nombre, negocio, teléfono o correo</label><input id="q" name="q" type="search" value="{{ $search }}" placeholder="Buscar lead"></div>
    <div><label for="service">Servicio</label><select id="service" name="service"><option value="">Todos</option>@foreach(\App\Models\Lead::SERVICES as $value => $label)<option value="{{ $value }}" @selected(request('service') === $value)>{{ $label }}</option>@endforeach</select></div>
    <div><label for="status">Estado</label><select id="status" name="status"><option value="">Todos</option>@foreach(\App\Models\Lead::STATUSES as $value => $label)<option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>@endforeach</select></div>
    <div class="lead-filter-actions"><button type="submit">Filtrar</button><x-admin.button variant="secondary" :href="route('admin.leads.index')">Limpiar</x-admin.button></div>
</x-admin.filter-panel>
@if($leads->count())
<div class="card table-wrap desktop-table"><table><thead><tr><th>Nombre</th><th>Negocio / recurso</th><th>Teléfono</th><th>Servicio</th><th>Estado</th><th>Fecha</th><th>Acción</th></tr></thead><tbody>
@foreach($leads as $lead)<tr><td><span class="table-primary">{{ $lead->name }}</span><span class="table-secondary">{{ $lead->email }}</span></td><td>{{ $lead->resource_name ?: ($lead->business_name ?: '—') }}</td><td>{{ $lead->phone }}</td><td>{{ \App\Models\Lead::SERVICES[$lead->interested_service] ?? '—' }}</td><td><span class="badge badge-lead-{{ $lead->status }}"><span class="badge-dot"></span>{{ \App\Models\Lead::STATUSES[$lead->status] ?? $lead->status }}</span></td><td>{{ $lead->created_at->format('d/m/Y H:i') }}</td><td><x-admin.button variant="secondary" class="btn-sm" :href="route('admin.leads.show', $lead)">Ver</x-admin.button></td></tr>@endforeach
</tbody></table></div>
<div class="mobile-cards">@foreach($leads as $lead)<article class="record-card"><div class="record-top"><div class="record-title">{{ $lead->name }}</div><span class="badge badge-lead-{{ $lead->status }}"><span class="badge-dot"></span>{{ \App\Models\Lead::STATUSES[$lead->status] ?? $lead->status }}</span></div><p class="record-meta">{{ $lead->resource_name ?: ($lead->business_name ?: 'Consulta directa') }} · {{ $lead->phone ?: $lead->email }}</p><p class="record-meta">{{ \App\Models\Lead::SERVICES[$lead->interested_service] ?? 'Sin servicio' }} · {{ $lead->created_at->format('d/m/Y H:i') }}</p><div class="record-actions"><x-admin.button variant="secondary" :href="route('admin.leads.show', $lead)">Ver detalle</x-admin.button></div></article>@endforeach</div>
{{ $leads->links() }}
@else
<x-admin.empty-state title="No hay leads para estos filtros" description="Las solicitudes recibidas aparecerán aquí." />
@endif
@endsection
