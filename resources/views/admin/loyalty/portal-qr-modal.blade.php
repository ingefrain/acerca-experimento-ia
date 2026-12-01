<div data-loyalty-inbox data-inbox-mode="counts" data-inbox-url="{{ route('admin.loyalty.qr.pending', ['organization_id' => $organization->id]) }}">
    <p data-inbox-status role="status" aria-live="polite" class="portal-pending-status">Actualización automática de solicitudes cada 15 segundos.</p>
    @include('admin.loyalty.inbox-notice')
    <dialog id="loyalty-portal-qr" data-portal-qr-dialog class="loyalty-celebration loyalty-operation-dialog loyalty-portal-qr-dialog" aria-labelledby="portal-qr-title">
        <h2 id="portal-qr-title">{{ $organization->name }}</h2>
        @if($portal)
        <p>Escanea para abrir tu tarjeta y solicitar tu visita</p>
        <img class="portal-qr-image" src="{{ route('admin.loyalty.qr.image', ['organization_id' => $organization->id]) }}" width="384" height="384" alt="QR de Fidelización de {{ $organization->name }}">
        <a id="loyalty-public-url" class="portal-qr-url" hidden href="{{ route('loyalty.portal', $portal->code) }}" rel="noreferrer">{{ route('loyalty.portal', $portal->code) }}</a>
        <div class="portal-qr-actions">
            <button type="button" class="btn" data-copy-loyalty-url aria-describedby="qr-copy-status" hidden>Copiar enlace</button>
            <a class="btn btn-secondary" href="{{ route('admin.loyalty.qr.image', ['organization_id' => $organization->id, 'download' => 1]) }}">Descargar QR</a>
        </div>
        <p id="qr-copy-status" role="status" aria-live="polite"></p>
        <a class="portal-qr-manual" data-qr-manual hidden href="{{ route('admin.loyalty.qr.show', ['organization_id' => $organization->id]) }}">Abrir página QR para copia manual</a>
        @else
        <p>{{ $portalIssue['message'] ?? 'El portal no está disponible en este momento.' }}</p>
        @if(($portalIssue['key'] ?? null) === 'privacy_notice' && $canManagePrivacy)
        <p><a class="btn btn-secondary" href="{{ route('admin.organization-privacy.index', ['organization' => $organization->id]) }}">Configurar aviso de privacidad</a></p>
        @elseif(in_array($portalIssue['key'] ?? null, ['program', 'portal_setup', 'portal_disabled'], true) && \Illuminate\Support\Facades\Gate::allows('update', $organization))
        <p><a class="btn btn-secondary" href="{{ route('admin.loyalty.configuration', ['organization_id' => $organization->id]) }}">Configurar Fidelización</a></p>
        @endif
        @endif

        @include('admin.loyalty.inbox-notice')
        <nav class="portal-qr-actions" aria-label="Consultar solicitudes">
            <a class="btn btn-secondary" href="{{ route('admin.loyalty.requests.index', ['organization_id' => $organization->id]) }}">Visitas</a>
            @can('create', \App\Models\LoyaltyCustomer::class)<a class="btn btn-secondary" href="{{ route('admin.loyalty.bindings.index', ['organization_id' => $organization->id]) }}">Vinculaciones</a>@endcan
        </nav>
        <div class="loyalty-dialog-actions portal-qr-close"><button type="button" class="btn" data-dialog-cancel autofocus>Cerrar</button></div>
    </dialog>
</div>
