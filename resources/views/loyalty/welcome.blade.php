<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow, noarchive">
    <meta name="referrer" content="no-referrer">
    <title>{{ $page ? 'Bienvenido · '.$page['business'] : 'Servicio no disponible' }} · ACERCA</title>
    <link rel="icon" href="{{ asset('assets/brand/favicon.ico') }}" type="image/x-icon">
    <link rel="stylesheet" href="{{ asset('assets/admin/admin.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/admin/loyalty.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/loyalty-welcome.css') }}">
</head>
<body class="loyalty-public loyalty-welcome">
<main>
    <p class="welcome-brand">ACERCA <span>Fidelización</span></p>
    <section class="card welcome-card" aria-labelledby="welcome-title">
    @if($page)
        <p class="welcome-eyebrow">Te damos la bienvenida</p>
        <h1 id="welcome-title">{{ $page['business'] }}</h1>
        <div class="welcome-program">
            <span class="welcome-symbol" aria-hidden="true">★</span>
            <h2>{{ $page['program'] }}</h2>
            <p>Cada visita cuenta. Conoce el programa de fidelización del establecimiento y sus recompensas.</p>
        </div>
        <p>El personal confirmará tu solicitud. Abrir esta página no registra una visita.</p>
        <a class="btn welcome-privacy" href="{{ route('loyalty.binding.register', request()->route('codigo')) }}">Solicitar registro o acceder</a>
        <a class="btn btn-secondary welcome-privacy" href="{{ $page['privacy_url'] }}" rel="noreferrer">Aviso de privacidad del establecimiento</a>
    @else
        <p class="welcome-eyebrow">Fidelización</p>
        <h1 id="welcome-title">Servicio no disponible</h1>
        <p>El autoservicio no está disponible en este momento. Consulta al establecimiento.</p>
    @endif
    </section>
    <p class="welcome-footer">Cerca de ti, en cada visita.</p>
</main>
</body>
</html>
