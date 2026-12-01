<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow, noarchive">
    <title>Mostrar QR · Fidelización · ACERCA</title>
    <link rel="stylesheet" href="{{ asset('assets/admin/admin.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/loyalty-qr.css') }}">
</head>
<body class="loyalty-qr-page">
<main>
    <p class="qr-brand">ACERCA · Fidelización</p>
    <h1>{{ $organization->name }}</h1>
    @if($portal)
        <p>Escanea con tu teléfono para abrir tu tarjeta y solicitar tu visita.</p>
        <img class="loyalty-qr-image" src="{{ route('admin.loyalty.qr.image', ['organization_id' => $organization->id]) }}" width="384" height="384" alt="QR del portal de Fidelización del establecimiento">
        <p>El personal confirmará la visita. Escanear no la acredita.</p>
        <a id="loyalty-public-url" class="qr-url" href="{{ $url }}" rel="noreferrer">{{ $url }}</a>
        <div class="qr-share-actions">
            <button class="btn" type="button" data-copy-loyalty-url aria-describedby="qr-copy-status" hidden>Copiar enlace</button>
            <a class="btn btn-secondary" href="{{ route('admin.loyalty.qr.image', ['organization_id' => $organization->id, 'download' => 1]) }}">Descargar QR</a>
        </div>
        <p id="qr-copy-status" role="status" aria-live="polite">Puedes seleccionar el enlace visible para copiarlo manualmente.</p>
        @if($localOnly)<p class="qr-local-note">Prueba local: este enlace sólo abre en este equipo. Para escanear desde otro teléfono se necesita un entorno accesible desde ese teléfono.</p>@endif
    @else
        <p role="status">{{ $portalIssue['message'] ?? 'El portal no está disponible en este momento.' }}</p>
        @if(($portalIssue['key'] ?? null) === 'privacy_notice' && $canManagePrivacy)
            <p><a class="btn btn-secondary" href="{{ route('admin.organization-privacy.index', ['organization' => $organization->id]) }}">Configurar aviso de privacidad</a></p>
        @elseif(in_array($portalIssue['key'] ?? null, ['program', 'portal_setup', 'portal_disabled'], true) && \Illuminate\Support\Facades\Gate::allows('update', $organization))
            <p><a class="btn btn-secondary" href="{{ route('admin.loyalty.configuration', ['organization_id' => $organization->id]) }}">Configurar Fidelización</a></p>
        @endif
    @endif
    <nav aria-label="Volver a Fidelización">
        <a class="btn" href="{{ route('admin.loyalty.requests.index', ['organization_id' => $organization->id]) }}">Ver solicitudes</a>
        <a class="btn btn-secondary" href="{{ route('admin.loyalty.index', ['organization_id' => $organization->id]) }}">Volver a clientes</a>
    </nav>
</main>
<script src="{{ asset('assets/loyalty-qr.js') }}?v={{ filemtime(public_path('assets/loyalty-qr.js')) }}" defer></script>
</body>
</html>
