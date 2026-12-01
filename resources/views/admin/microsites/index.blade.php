@extends('layouts.admin')
@section('title', 'Micrositios')
@section('subtitle', 'Experiencias públicas de tus clientes')
@section('content')
@include('admin.microsites.privacy-notice')
@if($productCapacity)<p class="muted">Fichas publicadas: {{ $productCapacity['used'] }} / {{ $productCapacity['capacity'] ?? 'capacidad no contratada' }}. Las fichas existentes se conservan; publicar requiere el servicio vigente y capacidad disponible.</p>@endif
@if($productCapacity && ($productCapacity['capacity'] !== null || $productCapacity['used'] > 0))@include('admin.microsites.photo-retention')@endif
@can('create', \App\Models\Microsite::class)@can('contracted-module', 'product-sheets')<p><a class="btn" href="{{ route('admin.microsites.create', ['kind'=>'product']) }}">Nueva ficha de producto</a></p>@endcan
@endcan
<div class="page-intro"><div><h2>Micrositios y fichas</h2><p>Presenta cada negocio y sus productos.</p></div>@if($canCreateMicrosite && auth()->user()->can('create', \App\Models\Microsite::class))<x-admin.button :href="route('admin.microsites.create')"><x-admin.icon name="plus" :size="17" /> Nuevo micrositio</x-admin.button>@endif</div>
@if($microsites->count())
<div class="card table-wrap desktop-table"><table><thead><tr><th>Nombre</th><th>Organización</th><th>Slug</th><th>Estado</th><th>URL</th><th>Acciones</th></tr></thead><tbody>
@foreach($microsites as $microsite)
<tr><td><span class="table-primary">{{ $microsite->title }}</span><span class="table-secondary">{{ $microsite->branch?->name ?? 'Sin sucursal' }}</span></td><td>{{ $microsite->organization->name }}</td><td>{{ $microsite->slug }}</td><td><x-admin.badge :status="$microsite->is_active ? 'active' : 'inactive'" /></td><td><x-admin.public-link-actions :url="route('microsites.public', $microsite->slug)" :qr-url="route('admin.microsites.share-qr', $microsite)" :name="$microsite->title" /></td><td><div class="table-actions"><x-admin.button variant="secondary" class="btn-sm" :href="route('admin.microsites.show', $microsite)">Ver</x-admin.button>@can('update', $microsite)<x-admin.button variant="ghost" class="btn-sm" :href="route('admin.microsites.edit', $microsite)">Editar</x-admin.button>@endcan
</div></td></tr>
@endforeach
</tbody></table></div>
<div class="mobile-cards">@foreach($microsites as $microsite)<article class="record-card"><div class="record-top"><div class="record-title">{{ $microsite->title }}</div><x-admin.badge :status="$microsite->is_active ? 'active' : 'inactive'" /></div><p class="record-meta">{{ $microsite->organization->name }} · {{ $microsite->slug }}</p><p class="record-meta url">{{ route('microsites.public', $microsite->slug) }}</p><div class="record-actions"><x-admin.button variant="secondary" :href="route('admin.microsites.show', $microsite)">Ver</x-admin.button>@can('update', $microsite)<x-admin.button variant="secondary" :href="route('admin.microsites.edit', $microsite)">Editar</x-admin.button>@endcan
<x-admin.public-link-actions :url="route('microsites.public', $microsite->slug)" :qr-url="route('admin.microsites.share-qr', $microsite)" :name="$microsite->title" /></div></article>@endforeach</div>
{{ $microsites->links() }}
@else
<x-admin.empty-state title="No hay micrositios todavía" description="Crea un micrositio para presentar un negocio y sus enlaces." :href="$canCreateMicrosite && auth()->user()->can('create', \App\Models\Microsite::class) ? route('admin.microsites.create') : null" action="Crear micrositio" />
@endif
@endsection
