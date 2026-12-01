<dialog class="loyalty-celebration loyalty-operation-dialog loyalty-share-dialog" id="loyalty-share" aria-labelledby="loyalty-share-title" @if(session('loyalty_share_open')) data-share-auto-open @endif>
    <h2 id="loyalty-share-title">Compartir tarjeta</h2><p><strong>{{ $customer->name }}</strong></p>
    @if($customer->public_token)
        @php($publicUrl = route('loyalty.public', ['token' => $customer->public_token]))
        <img class="loyalty-share-qr" src="{{ route('admin.loyalty.qr', [$customer->id, 'organization_id' => $organization->id]) }}" alt="Código QR para consultar la tarjeta de {{ $customer->name }}" width="360" height="360">
        <label for="loyalty-public-url">Enlace público</label><input id="loyalty-public-url" type="text" readonly value="{{ $publicUrl }}">
        <p class="loyalty-share-actions"><button type="button" class="btn btn-secondary" data-loyalty-copy>Copiar enlace</button><button type="button" class="btn btn-secondary" data-loyalty-native-share hidden>Compartir</button></p>
        <p class="loyalty-share-status" role="status" aria-live="polite"></p>
        <p class="muted">Quien tenga este enlace podrá consultar la tarjeta y sus recompensas. Compártelo con el consumidor.</p>
        <a class="btn btn-secondary" href="{{ $publicUrl }}" target="_blank" rel="noopener noreferrer">Abrir portal</a>
    @else
        <p>El enlace público está deshabilitado.</p>
    @endif
    @can('manageState', $customer)
        @if($customer->public_token)
        <details class="loyalty-share-management"><summary>Administrar enlace</summary><p>Al regenerarlo o desactivarlo, el enlace y el QR anteriores dejarán de funcionar.</p>
        @endif
        @foreach($customer->public_token ? ['regenerate' => 'Regenerar enlace', 'disable' => 'Desactivar enlace'] : ['enable' => 'Generar enlace'] as $action => $label)
            <form method="POST" action="{{ route('admin.loyalty.public-link', [$customer->id, 'organization_id' => $organization->id]) }}">
                @formStart('loyalty-share') @csrf<input type="hidden" name="action" value="{{ $action }}">
                <button type="submit" class="{{ $action === 'disable' ? 'loyalty-danger' : 'btn-secondary' }}">{{ $label }}</button>
            </form>
        @endforeach
        @if($customer->public_token)</details>@endif
    @else
        @if(!$customer->public_token)<p>Solicita al administrador del negocio que genere el enlace.</p>@endif
    @endcan
    <div class="loyalty-dialog-actions"><button type="button" class="btn btn-secondary" data-dialog-cancel>Cerrar</button></div>
</dialog>
