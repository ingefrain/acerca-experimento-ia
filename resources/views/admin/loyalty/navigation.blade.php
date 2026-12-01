@php($navPending = app(\App\Services\LoyaltyPendingRequests::class)->ids($organization->id))
<nav class="loyalty-navigation" aria-label="Fidelización"><div class="actions loyalty-nav-icons">
    <a class="btn {{ request()->routeIs('admin.loyalty.index','admin.loyalty.customers.*') ? '' : 'btn-secondary' }}" href="{{ route('admin.loyalty.index', ['organization_id' => $organization->id]) }}" aria-label="Clientes" title="Clientes" @if(request()->routeIs('admin.loyalty.index','admin.loyalty.customers.*')) aria-current="page" @endif><x-admin.icon name="users" size="20" /></a>
    @can('create', \App\Models\LoyaltyVisit::class)
    @if(request()->routeIs('admin.loyalty.index'))
    <button type="button" class="btn btn-secondary" data-portal-qr-open aria-label="Mostrar QR de Fidelización" title="Mostrar QR de Fidelización" aria-haspopup="dialog" aria-controls="loyalty-portal-qr" hidden><x-admin.icon name="qr" size="20" /></button>
    <a data-portal-qr-fallback class="btn btn-secondary" href="{{ route('admin.loyalty.qr.show', ['organization_id' => $organization->id]) }}" aria-label="Mostrar QR de Fidelización" title="Mostrar QR de Fidelización"><x-admin.icon name="qr" size="20" /></a>
    @else
    <a class="btn btn-secondary" href="{{ route('admin.loyalty.qr.show', ['organization_id' => $organization->id]) }}" aria-label="Mostrar QR de Fidelización" title="Mostrar QR de Fidelización"><x-admin.icon name="qr" size="20" /></a>
    @endif
    @endcan
    @can('update', $organization)
    <a class="btn {{ request()->routeIs('admin.loyalty.configuration*') ? '' : 'btn-secondary' }}" href="{{ route('admin.loyalty.configuration', ['organization_id' => $organization->id]) }}" aria-label="Configuración" title="Configuración" @if(request()->routeIs('admin.loyalty.configuration*')) aria-current="page" @endif><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="m9 3-.7 3-2.5 1-2.7-1.1L1.6 8.5l2 2.2v2.6l-2 2.2 1.5 2.6L5.8 17l2.5 1L9 21h6l.7-3 2.5-1 2.7 1.1 1.5-2.6-2-2.2v-2.6l2-2.2-1.5-2.6L18.2 7l-2.5-1L15 3z"/><circle cx="12" cy="12" r="3"/></svg></a>
    @endcan
    <button type="button" class="btn btn-secondary loyalty-sound-preview" data-loyalty-sound data-sound-preview aria-label="Activar y probar sonido" aria-pressed="false" title="Activar y probar sonido"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M11 5 6 9H3v6h3l5 4zM15 8a6 6 0 0 1 0 8M18 5a10 10 0 0 1 0 14"/></svg></button>
</div><div class="actions loyalty-nav-text">
    <a class="btn loyalty-requests-link {{ request()->routeIs('admin.loyalty.requests.*') ? '' : 'btn-secondary' }}" href="{{ route('admin.loyalty.requests.index', ['organization_id' => $organization->id]) }}" @if(request()->routeIs('admin.loyalty.requests.*')) aria-current="page" @endif>Visitas <span data-loyalty-badge="visits" class="loyalty-pending-badge {{ count($navPending['visits']) ? '' : 'is-zero' }}" aria-label="{{ count($navPending['visits']) }} pendientes">{{ count($navPending['visits']) }}</span></a>
    @can('create', \App\Models\LoyaltyCustomer::class)
    <a class="btn loyalty-requests-link {{ request()->routeIs('admin.loyalty.bindings.*') ? '' : 'btn-secondary' }}" href="{{ route('admin.loyalty.bindings.index', ['organization_id' => $organization->id]) }}" @if(request()->routeIs('admin.loyalty.bindings.*')) aria-current="page" @endif>Vinculaciones <span data-loyalty-badge="bindings" class="loyalty-pending-badge {{ count($navPending['bindings']) ? '' : 'is-zero' }}" aria-label="{{ count($navPending['bindings']) }} pendientes">{{ count($navPending['bindings']) }}</span></a>
    @endcan
</div></nav>

@can('create', \App\Models\LoyaltyVisit::class)
@include('admin.loyalty.request-dialog')
@if(!request()->routeIs('admin.loyalty.index', 'admin.loyalty.requests.index', 'admin.loyalty.bindings.index'))
<div hidden data-loyalty-inbox data-inbox-mode="counts" data-inbox-url="{{ route('admin.loyalty.qr.pending', ['organization_id' => $organization->id]) }}">
    <span data-inbox-status class="sr-only" role="status"></span>
    @include('admin.loyalty.inbox-notice')
</div>
@push('scripts')<script src="{{ asset('assets/admin/loyalty-inbox.js') }}?v={{ filemtime(public_path('assets/admin/loyalty-inbox.js')) }}" defer></script>@endpush
@endif
@endcan

@once
@push('scripts')<script src="{{ asset('assets/loyalty-sound.js') }}" data-sound-scope="admin:{{ $organization->id }}" defer></script>@endpush
@endonce
