@push('public-link-styles')<link rel="stylesheet" href="{{ asset('assets/admin/public-links.css') }}"><link rel="stylesheet" href="{{ asset('assets/admin/activation-qr.css') }}">@endpush
<section class="card activation-delivery" data-client-activation data-csrf="{{ csrf_token() }}" data-endpoint="{{ route('admin.clients.activation-delivery', $organization) }}" aria-label="Activación del cliente">
    <h2>Activa su acceso ahora</h2>
    <p>El cliente puede escanear el QR y elegir su propia contraseña. La invitación por correo sigue disponible.</p>
    <div class="public-link-actions">
        <button type="button" data-activation-open>Mostrar QR de activación</button>
        <button type="button" class="btn btn-secondary" data-activation-copy>Copiar enlace</button>
    </div>
    <p class="muted">Credencial temporal: entrégala sólo al cliente. Esta confirmación está disponible durante 10 minutos; el enlace conserva su vigencia y uso único actuales.</p>
    <p data-activation-status role="status" aria-live="polite"></p>
    <dialog class="public-link-dialog" aria-labelledby="activation-qr-title">
        <h2 id="activation-qr-title">Activación del cliente</h2>
        <p class="public-link-name">{{ $organization->name }}</p>
        <img data-activation-qr alt="QR para activar la cuenta del cliente" hidden>
        <p data-activation-modal-status role="status" aria-live="polite"></p>
        <div class="public-link-dialog-actions"><button type="button" data-activation-copy>Copiar enlace</button><button type="button" class="btn btn-secondary" data-activation-close>Cerrar</button></div>
    </dialog>
</section>
@push('scripts')<script src="{{ asset('assets/admin/activation-qr.js') }}?v={{ filemtime(public_path('assets/admin/activation-qr.js')) }}" defer></script>@endpush
