<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow, noarchive">
    <meta name="referrer" content="no-referrer">
    <title>Mi tarjeta de fidelización · ACERCA</title>
    <link rel="icon" href="{{ asset('assets/brand/favicon.ico') }}" type="image/x-icon">
    <link rel="stylesheet" href="{{ asset('assets/admin/admin.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/admin/loyalty.css') }}?v={{ filemtime(public_path('assets/admin/loyalty.css')) }}">
</head>
<body class="loyalty-public {{ isset($device) ? 'loyalty-self-service' : '' }}">
<main>
@if(!$page)
    <section class="card loyalty-public-unavailable"><h1>Enlace no disponible</h1><p>Consulta con el negocio para obtener un enlace vigente.</p></section>
@else
    <header class="loyalty-public-heading"><p>{{ $page['business'] }}</p><h1>Hola, {{ $page['consumer'] }}</h1><p>Esta es tu tarjeta de fidelización.</p></header>
    <section class="loyalty-preview loyalty-live-card" style="--loyalty-color: {{ $page['color'] }}; --loyalty-surface: {{ $page['surface'] }}; --loyalty-ink: {{ $page['ink'] }}; --loyalty-readable: {{ $page['readable_color'] }}" aria-label="Tu tarjeta">
        @if($page['logo_url'] ?? null)<img class="loyalty-program-logo" src="{{ $page['logo_url'] }}" alt="Logo de {{ $page['business'] }}">@endif
        @isset($device)
            <div class="loyalty-card-visit-cta-slot">@include('loyalty.visit-request-cta')</div>
        @endisset
        <div class="loyalty-eyebrow">Ciclo {{ $page['cycle'] }}</div>
        <h2>{{ $page['program'] }}</h2>
        <div class="loyalty-preview-meta"><strong>Tus visitas</strong><span>{{ $page['count'] }} / {{ $page['total'] }}</span></div>
        <div class="loyalty-circles" aria-label="{{ $page['count'] }} de {{ $page['total'] }} visitas">
        @for($position = 1; $position <= $page['total']; $position++)
            @php($milestone = $page['milestones']->firstWhere('position', $position))
            <span class="loyalty-circle {{ $position <= $page['count'] ? 'is-visited' : '' }} {{ $milestone ? 'is-reward' : '' }}" aria-label="Visita {{ $position }}{{ $position <= $page['count'] ? ' registrada' : ' pendiente' }}{{ $milestone ? ', recompensa: '.$milestone['description'] : '' }}">{{ $milestone ? '★' : $position }}</span>
        @endfor
        </div>
        @if($page['count'] === $page['total'])
            <p class="loyalty-cycle-completed"><strong>¡Tarjeta completada!</strong> Tu próxima visita comenzará un nuevo ciclo.</p>
        @elseif($page['count'] === 0)
            <p class="muted">Tu tarjeta está lista. Visita el negocio para comenzar.</p>
        @endif
        @if($page['next'])
            <div class="loyalty-next-reward"><span aria-hidden="true">★</span><p>Próxima recompensa: <strong>{{ $page['next']['description'] }}</strong><br>Te {{ $page['next']['position'] - $page['count'] === 1 ? 'falta 1 visita' : 'faltan '.($page['next']['position'] - $page['count']).' visitas' }}.</p></div>
        @endif
        <ul class="loyalty-preview-rewards" aria-label="Recompensas de esta tarjeta">
        @forelse($page['milestones'] as $milestone)<li>Visita {{ $milestone['position'] }}: {{ $milestone['description'] }}</li>
        @empty<li>Esta tarjeta todavía no tiene recompensas configuradas.</li>@endforelse
        </ul>
    </section>
    @isset($device)
        @include('loyalty.visit-request')
    @endisset
    @if(count($page['celebration']['events']))
    <button type="button" class="btn" data-open-rewards hidden>Ver mis recompensas</button>
    <dialog class="loyalty-celebration loyalty-public-reward-dialog" data-loyalty-celebration aria-labelledby="public-reward-title" aria-describedby="public-reward-intro">
        <span class="loyalty-celebration-icon" aria-hidden="true">★</span>
        <h2 id="public-reward-title">¡Felicidades!</h2>
        <p id="public-reward-intro">Consulta las recompensas de tus visitas y su estado.</p>
        <ul class="loyalty-public-earned-list">
        @foreach($page['celebration']['events'] as $reward)
            <li><strong class="loyalty-earned-description">{{ $reward['description'] }}</strong><p>{{ $reward['redeemed'] ? 'Aplicada con tu visita' : 'Pendiente de canje en el negocio' }}</p></li>
        @endforeach
        </ul>
        <button type="button" class="btn" data-close-rewards autofocus>Continuar</button>
    </dialog>
    @endif
    <script type="application/json" id="loyalty-celebration-events">{!! json_encode($page['celebration'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}</script>
    <script src="{{ asset('assets/admin/loyalty-public.js') }}?v={{ filemtime(public_path('assets/admin/loyalty-public.js')) }}" defer></script>
    <section class="card loyalty-pending-rewards"><h2>Tus recompensas obtenidas</h2>
        @forelse($page['rewards'] as $reward)
        <article class="loyalty-reward-item"><span class="loyalty-item-icon" aria-hidden="true">★</span><div><strong>{{ $reward['description'] }}</strong><p class="muted">Ciclo {{ $reward['cycle'] }} · Visita {{ $reward['position'] }}</p><span class="badge {{ $reward['redeemed'] ? 'badge-inactive' : 'badge-active' }}">{{ $reward['redeemed'] ? 'Aplicada' : 'Pendiente de canje' }}</span></div></article>
        @empty<p class="muted">Aún no tienes recompensas obtenidas.</p>@endforelse
        {{ $page['pagination'] }}
    </section>
    @isset($device)
    <section class="card"><p>Acceso guardado en este navegador hasta {{ $device->expires_at->format('d/m/Y') }}. El navegador puede eliminar sus datos antes.</p>
    @if($device->expires_at->lte(now()->addDays(30)))<p><a class="btn" href="{{ route('loyalty.device.renew',$codigo) }}">Renovar acceso</a></p>@endif
    <a class="btn btn-secondary loyalty-device-forget-secondary" href="{{ route('loyalty.device.forget',$codigo) }}">Olvidar este dispositivo</a></section>
    @endisset
    <p class="loyalty-public-caption">Consulta informativa. El negocio registra tus visitas y realiza los canjes.</p>
@endif
</main>
</body>
</html>
