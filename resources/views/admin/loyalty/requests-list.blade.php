@php
    $context = ['organization_id' => $organization->id, 'history_page' => request('history_page', 1), 'pending_page' => request('pending_page', 1)];
    $labels = ['pending' => 'Pendiente', 'approved' => 'Aprobada', 'rejected' => 'Rechazada', 'expired' => 'Vencida'];
    $zone = config('acerca.timezone');
@endphp
<section aria-labelledby="pending-heading">
    <div class="requests-section-heading"><h2 id="pending-heading">Pendientes <span class="request-count">{{ $pending->total() }}</span></h2></div>
    <div class="requests-grid">
    @forelse($pending as $item)
        @include('admin.loyalty.request-card')
    @empty
        <div class="card requests-empty"><h3>No hay solicitudes pendientes</h3><p>Cuando llegue una solicitud, podrás revisarla aquí.</p></div>
    @endforelse
    </div>
    <div class="pagination">{{ $pending->links('admin.partials.pagination') }}</div>
</section>
<section aria-labelledby="history-heading">
    <h2 id="history-heading">Historial reciente</h2>
    <div class="requests-grid">
    @forelse($history as $item)
        <article class="card request-card">
            <div class="request-card-heading"><h3>{{ $item->customer->name }}</h3><span class="request-state request-state-{{ $item->status }}">{{ $labels[$item->status] }}</span></div>
            <p class="muted">Solicitud #{{ $item->id }}</p>
            <dl class="request-details">
                <div><dt>Solicitada</dt><dd>{{ $item->created_at->timezone($zone)->format('d/m/Y H:i:s') }}</dd></div>
                <div><dt>Resolución</dt><dd>{{ $item->resolved_at?->timezone($zone)->format('d/m/Y H:i:s') }}</dd></div>
                <div><dt>Responsable</dt><dd>{{ $item->resolvedBy?->name ?? 'Sistema · vencimiento' }}</dd></div>
                <div><dt>Visita</dt><dd>@if($item->loyalty_visit_id)<a href="{{ route('admin.loyalty.customers.show', ['loyaltyCustomer' => $item->loyalty_customer_id, 'organization_id' => $organization->id]) }}">#{{ $item->loyalty_visit_id }} · Ver tarjeta</a>@if($item->visit?->voided_at) · Anulada @endif @else No acreditada @endif</dd></div>
            </dl>
        </article>
    @empty
        <div class="card requests-empty"><p>Aún no hay solicitudes resueltas.</p></div>
    @endforelse
    </div>
    <div class="pagination">{{ $history->links('admin.partials.pagination') }}</div>
</section>
