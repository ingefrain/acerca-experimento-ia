<link rel="stylesheet" href="{{ asset('assets/loyalty-notices.css') }}">
<div data-inbox-notice data-pending-ids="{{ json_encode(app(\App\Services\LoyaltyPendingRequests::class)->ids($organization->id)) }}" class="loyalty-notice" role="status" aria-live="polite" aria-atomic="true" hidden>
    <strong data-notice-message></strong>
    <nav aria-label="Abrir solicitudes">
        <a data-notice-visits href="{{ route('admin.loyalty.requests.index', ['organization_id' => $organization->id]) }}" hidden>Ver visitas</a>
        @can('create', \App\Models\LoyaltyCustomer::class)<a data-notice-bindings href="{{ route('admin.loyalty.bindings.index', ['organization_id' => $organization->id]) }}" hidden>Ver vinculaciones</a>@endcan
    </nav>
</div>
