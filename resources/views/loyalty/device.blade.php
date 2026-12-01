<!doctype html>
<html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex,nofollow"><meta name="referrer" content="no-referrer"><title>Acceso a Fidelización · ACERCA</title>
<link rel="stylesheet" href="{{ asset('assets/admin/admin.css') }}"><link rel="stylesheet" href="{{ asset('assets/admin/loyalty.css') }}"><link rel="stylesheet" href="{{ asset('assets/loyalty-welcome.css') }}"><link rel="stylesheet" href="{{ asset('assets/loyalty-binding.css') }}">
@if($screen==='cookies')<script src="{{ asset('assets/loyalty-cookies.js') }}" defer></script>@endif
</head><body class="loyalty-public loyalty-welcome binding-public"><main><p class="welcome-brand">ACERCA <span>Fidelización</span></p><section class="card welcome-card"><p class="welcome-eyebrow">{{ $page['business'] }}</p>
@if($errors->any())<div role="alert" class="binding-alert">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
@if($screen==='cookies')
<div data-cookie-check data-start="{{ route('loyalty.cookies.start',$codigo) }}" data-check="{{ route('loyalty.cookies.check',$codigo) }}" data-next="{{ route('loyalty.binding.register',$codigo) }}">
<h1 data-cookie-title>Comprobando el navegador...</h1><p data-cookie-message role="status" aria-live="polite">Un momento, por favor.</p>
<button class="btn binding-primary" type="button" data-cookie-retry hidden>Volver a comprobar</button><p><a href="{{ route('loyalty.cookies.help',$codigo) }}">¿Cómo habilitarlas?</a></p><noscript>Activa JavaScript para comprobar las cookies antes de continuar.</noscript></div>
@elseif($screen==='session')
<h1>La sesión no es consistente</h1><p>La sesión o la comprobación venció. Actualiza para continuar. Esto no indica que las cookies estén bloqueadas.</p><a class="btn binding-primary" href="{{ route('loyalty.binding.register',$codigo) }}">Volver a comprobar</a>
@elseif($screen==='help')
<h1>Permite cookies de este sitio</h1><p>Busca la configuración de privacidad o los permisos del sitio en tu navegador y permite guardar datos para este sitio. No necesitas habilitar cookies de terceros ni desactivar todas las protecciones.</p>
<details @if(($preferredBrowser ?? '')==='chromium') open @endif><summary class="binding-secondary">Chrome o Edge</summary><p>Revisa los permisos del sitio y el almacenamiento de datos en el dispositivo. Permite que este sitio guarde datos.</p></details>
<details @if(($preferredBrowser ?? '')==='safari') open @endif><summary class="binding-secondary">Safari</summary><p>Revisa en los ajustes de Safari si está activado el bloqueo de todas las cookies.</p></details>
<details @if(($preferredBrowser ?? '')==='firefox') open @endif><summary class="binding-secondary">Firefox</summary><p>Revisa las excepciones de cookies y datos del sitio en Privacidad y seguridad.</p></details>
<p>Si estás dentro de otra aplicación, abre este enlace en tu navegador habitual. No podemos trasladar un acceso entre navegadores.</p><p>En navegación privada o al borrar datos, el acceso puede perderse antes de los 180 días.</p><a class="btn binding-primary" href="{{ route('loyalty.binding.register',$codigo) }}">Volver a comprobar</a>
@elseif($screen==='renew')
<h1>Conserva tu acceso</h1><p>Tu acceso vence el {{ $device->expires_at->format('d/m/Y') }}.</p>
@if($canRenew)<p>Puedes renovarlo por 180 días desde hoy sin volver a registrarte.</p><form method="POST" action="{{ route('loyalty.device.renew',$codigo) }}">@csrf<button class="btn binding-primary">Renovar acceso</button></form>@else<p>Podrás renovar durante los últimos 30 días de vigencia.</p>@endif
<a class="btn binding-secondary" href="{{ route('loyalty.binding.card',$codigo) }}">Volver a mi tarjeta</a>
@elseif($screen==='forget')
<h1>¿Olvidar este dispositivo?</h1><p>Para volver a entrar necesitarás confirmación presencial.</p><p>Tu tarjeta, visitas y recompensas se conservan.</p><form method="POST" action="{{ route('loyalty.device.forget',$codigo) }}">@csrf<button class="btn binding-primary" name="confirmed" value="1">Sí, olvidar</button></form><a class="btn binding-secondary" href="{{ route('loyalty.binding.card',$codigo) }}">Cancelar</a>
@elseif($screen==='notice')
<h1>Revisa el aviso vigente</h1><a href="{{ $page['privacy_url'] }}" target="_blank" rel="noopener noreferrer">Aviso de privacidad</a><form method="POST" action="{{ route('loyalty.device.notice',$codigo) }}">@csrf<label class="binding-check"><input type="checkbox" name="notice_reviewed" value="1" required>He revisado la versión vigente.</label><button class="btn binding-primary">Continuar</button></form>
@else
<h1>Vuelve a confirmar tu acceso</h1><p>No pudimos validar el acceso de este navegador. El personal te ayudará a recuperar tu tarjeta.</p><a class="btn binding-primary" href="{{ route('loyalty.binding.register',$codigo) }}">Solicitar vinculación</a>
@endif
</section></main></body></html>
