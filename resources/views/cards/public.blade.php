<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="color-scheme" content="light">
    <title>Tarjeta {{ $card->folio }} · ACERCA</title>
    <link rel="stylesheet" href="{{ asset('assets/cards/public-card.css').'?v='.filemtime(public_path('assets/cards/public-card.css')) }}">
</head>
<body>
<main class="public-card" aria-labelledby="card-title">
    <img class="public-card__logo" src="{{ asset('assets/brand/logo-acerca.png') }}" alt="ACERCA · Acerca tu negocio a tus clientes" width="680" height="220">
    <p class="public-card__eyebrow">TARJETA NFC / QR</p>
    <h1 id="card-title">{{ $card->folio }}</h1>
    <p class="public-card__folio-label">Folio de esta tarjeta</p>

    <div class="public-card__status">Esta tarjeta está pendiente de activación. Su destino aparecerá cuando sea asignada.</div>

    <p class="public-card__hint">Escanea el QR para volver a esta tarjeta.</p>
    <div class="public-card__qr"><img src="{{ $qrImage }}" alt="Código QR permanente del folio {{ $card->folio }}"></div>
</main>
</body>
</html>
