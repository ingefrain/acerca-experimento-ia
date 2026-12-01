@extends('layouts.admin')
@section('title', 'Organizaciones')
@section('subtitle', 'Clientes y negocios de ACERCA')
@section('content')
<div class="page-intro"><div><h2>Clientes</h2><p>Administra la información principal de cada organización.</p></div><x-admin.button :href="route('admin.organizations.create')"><x-admin.icon name="plus" :size="17" /> Nueva organización</x-admin.button></div>
@if($organizations->count())
<div class="card table-wrap desktop-table"><table><thead><tr><th>Nombre</th><th>Slug</th><th>Estado</th><th>Acciones</th></tr></thead><tbody>
@foreach($organizations as $organization)
<tr><td><span class="table-primary">{{ $organization->name }}</span></td><td>{{ $organization->slug }}</td><td><x-admin.badge :status="$organization->is_active ? 'active' : 'inactive'">{{ $organization->is_active ? 'Activa' : 'Inactiva' }}</x-admin.badge></td><td><div class="table-actions"><x-admin.button variant="secondary" class="btn-sm" :href="route('admin.organizations.show', $organization)">Ver</x-admin.button><x-admin.button variant="ghost" class="btn-sm" :href="route('admin.organizations.edit', $organization)">Editar</x-admin.button></div></td></tr>
@endforeach
</tbody></table></div>
<div class="mobile-cards">@foreach($organizations as $organization)<article class="record-card"><div class="record-top"><div class="record-title">{{ $organization->name }}</div><x-admin.badge :status="$organization->is_active ? 'active' : 'inactive'">{{ $organization->is_active ? 'Activa' : 'Inactiva' }}</x-admin.badge></div><p class="record-meta">{{ $organization->slug }}</p><div class="record-actions"><x-admin.button variant="secondary" :href="route('admin.organizations.show', $organization)">Ver</x-admin.button><x-admin.button variant="secondary" :href="route('admin.organizations.edit', $organization)">Editar</x-admin.button></div></article>@endforeach</div>
{{ $organizations->links() }}
@else
<x-admin.empty-state title="No hay organizaciones todavía" description="Crea una organización para comenzar a administrar sus experiencias." :href="route('admin.organizations.create')" action="Crear organización" />
@endif
@endsection
