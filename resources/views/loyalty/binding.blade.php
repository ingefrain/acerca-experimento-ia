<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow, noarchive"><meta name="referrer" content="no-referrer">
<title>Registro · {{ $page['business'] }} · ACERCA</title>
<link rel="stylesheet" href="{{ asset('assets/admin/admin.css') }}">
<link rel="stylesheet" href="{{ asset('assets/admin/loyalty.css') }}">
<link rel="stylesheet" href="{{ asset('assets/loyalty-welcome.css') }}">
<link rel="stylesheet" href="{{ asset('assets/loyalty-binding.css') }}">
<script src="{{ asset('assets/loyalty-binding.js') }}" defer></script>
<script src="{{ asset('assets/loyalty-auto-access.js') }}" defer></script>
@if($screen === 'register' && !$cookiesVerified)<script src="{{ asset('assets/loyalty-cookies.js') }}" defer></script>@endif
<link rel="stylesheet" href="{{ asset('assets/loyalty-notices.css') }}">
<script src="{{ asset('assets/loyalty-consumer-poll.js') }}" defer></script>
</head>
<body class="loyalty-public loyalty-welcome binding-public"><main>
<p class="welcome-brand">ACERCA <span>Fidelización</span></p>
<section class="card welcome-card" @if($screen === 'status' && !$changed && $binding?->status === 'pending') data-consumer-poll data-poll-kind="binding" data-poll-id="{{ $binding->id }}" data-poll-url="{{ route('loyalty.binding.status', $codigo) }}" @endif>
<p data-consumer-notice class="loyalty-notice" role="status" aria-live="polite" aria-atomic="true" hidden></p>
<p class="welcome-eyebrow">{{ $page['business'] }}</p>
<div data-network-message role="status" hidden>Sin conexión. No podemos comprobar el estado. Vuelve a actualizar cuando tengas conexión.</div>
@if($errors->any())<div class="binding-alert" role="alert">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
@if($screen === 'register')
<h1>Tu tarjeta de beneficios</h1><p>Regístrate para participar en {{ $page['program'] }}. El personal confirmará tu acceso.</p>
<form method="POST" action="{{ route('loyalty.binding.submit', $codigo) }}" data-binding-form data-cookie-ready="{{ $cookiesVerified ? 'true' : 'false' }}">
@csrf<input type="hidden" name="key" value="{{ $key }}"><input type="hidden" name="notice_version" value="{{ $notice['version'] }}">
<label for="binding-name">Nombre</label><input id="binding-name" name="name" autocomplete="name" maxlength="255" required>
<label for="binding-phone">Teléfono mexicano</label><input id="binding-phone" name="phone" type="tel" inputmode="tel" autocomplete="tel" maxlength="40" placeholder="Ejemplo: 33 1234 5678" required>
<p class="binding-note">Escribe los 10 dígitos de tu teléfono. También puedes incluir +52.</p>
<label class="binding-check"><input type="checkbox" name="privacy_accepted" value="1" required><span>Acepto el <a href="{{ $page['privacy_url'] }}" target="_blank" rel="noopener noreferrer">aviso de privacidad</a></span></label>
@if(!$cookiesVerified)
<div data-cookie-check data-inline="true" data-start="{{ route('loyalty.cookies.start', $codigo) }}" data-check="{{ route('loyalty.cookies.check', $codigo) }}" hidden>
<h2 data-cookie-title></h2><p data-cookie-message role="status" aria-live="polite"></p>
<button class="btn binding-secondary" type="button" data-cookie-retry hidden>Volver a comprobar</button>
<p><a href="{{ route('loyalty.cookies.help', $codigo) }}" target="_blank" rel="noopener noreferrer">¿Cómo habilitarlas?</a></p>
</div><noscript><p>Activa JavaScript para comprobar las cookies antes de enviar tu solicitud.</p></noscript>
@endif
<button type="submit" class="btn binding-primary" @disabled(!$cookiesVerified)>Solicitar registro</button>
<p class="binding-note">El personal confirmará tu solicitud. No se acredita una visita.</p>
</form>
@elseif($changed)
<h1>Revisa el aviso vigente</h1><p>El aviso de privacidad cambió. Revísalo antes de continuar.</p>
<a href="{{ $page['privacy_url'] }}" target="_blank" rel="noopener noreferrer">Aviso de privacidad del establecimiento</a>
<form method="POST" action="{{ route('loyalty.binding.notice', $codigo) }}">@csrf
<label class="binding-check"><input type="checkbox" name="notice_reviewed" value="1" required> He revisado la versión vigente.</label><button type="submit" class="btn binding-primary">Continuar</button></form>
@elseif($screen === 'card')
<h1>Tu tarjeta</h1><p>{{ $page['program'] }}</p>
<p class="binding-total">{{ $card->visits_count }} / {{ $card->visits_required }} visitas</p>
<p>El registro o la recuperación no acreditó ninguna visita ni recompensa.</p><p class="binding-note">Acceso temporal de esta sesión. La gestión de dispositivos estará disponible en una entrega posterior.</p>
@elseif($active)
<div class="binding-symbol" aria-hidden="true">✓</div><h1>¡Acceso autorizado!</h1>
<p>Ya puedes acceder a tu tarjeta.</p><div class="binding-alert">No se ha acreditado ninguna visita.</div>
<a class="btn binding-primary" href="{{ route('loyalty.binding.card', $codigo) }}">Ver mi tarjeta</a>
<p class="binding-note">Acceso temporal por 30 minutos desde la vinculación. No es un acceso persistente.</p>
@elseif($binding?->status === 'authorized' || ($recoverable ?? false))
<div class="binding-symbol" aria-hidden="true">✓</div><h1>¡Acceso autorizado!</h1><p>Completa el acceso en este navegador antes de que venza la solicitud.</p>
<div class="binding-alert">No se ha acreditado ninguna visita.</div>
<form method="POST" action="{{ route('loyalty.binding.redeem', $codigo) }}" data-binding-form data-auto-access>@csrf<button type="submit" class="btn binding-primary">Completar acceso</button><p class="binding-note" data-auto-access-message role="status">Continuaremos automáticamente en 10 segundos.</p></form>
@elseif($binding?->status === 'pending')
<div data-consumer-wait><div class="binding-symbol" aria-hidden="true">◷</div><h1>Solicitud enviada</h1><p>Indica tu nombre al personal para que confirme tu solicitud.</p>
<p class="binding-status">◷ En espera</p>
<p><span data-countdown="{{ $binding->expires_at->toIso8601String() }}">{{ max(0, (int) ceil(now()->diffInSeconds($binding->expires_at, false) / 60)) }} min restantes</span></p>
</div><a data-consumer-retry class="btn binding-primary" href="{{ route('loyalty.binding.register', $codigo) }}" hidden>Volver a solicitar</a>
<a class="btn binding-secondary" href="{{ route('loyalty.binding.status', $codigo) }}" data-refresh>Actualizar estado</a><p class="binding-note">Todavía no se ha concedido acceso a una tarjeta.</p>
@else
<h1>{{ $binding?->status === 'rejected' ? 'Solicitud no autorizada' : ($binding?->status === 'consumed' ? 'Acceso temporal finalizado' : 'Solicitud vencida') }}</h1>
<p>Consulta al personal. Puedes iniciar otra solicitud, sujeta a límites de frecuencia.</p><p>No se ha acreditado ninguna visita.</p>
<a class="btn binding-primary" href="{{ route('loyalty.binding.register', $codigo) }}">Volver a solicitar</a>
@endif
</section></main></body></html>
