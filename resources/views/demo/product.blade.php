@extends('layouts.public')
@php
    $seoTitle = $demo['title'].' · Demostración ACERCA';
    $seoDescription = $demo['description'];
@endphp
@section('styles')
@if($product === 'fidelizacion')<link rel="stylesheet" href="{{ asset('assets/admin/loyalty.css') }}?v={{ filemtime(public_path('assets/admin/loyalty.css')) }}">@endif
<link rel="stylesheet" href="{{ asset('assets/landing/landing.css') }}?v={{ filemtime(public_path('assets/landing/landing.css')) }}">
<link rel="stylesheet" href="{{ asset('assets/landing/product-demos.css') }}?v={{ filemtime(public_path('assets/landing/product-demos.css')) }}">
@endsection
@section('content')
<div class="landing product-demo" data-product-demo="{{ $product }}">
    <header class="demo-header container"><a class="brand" href="{{ route('landing') }}"><img src="{{ asset('assets/brand/logo-acerca.png') }}" alt="ACERCA"></a><a href="{{ route('landing') }}#demo">← Ver otros productos</a></header>
    <main class="container">
        <div class="demo-intro"><span class="chip">Demostración · datos de ejemplo</span><p class="eyebrow text-gradient-brand">{{ $demo['title'] }}</p><h1>{{ $demo['description'] }}</h1><p>Explora la experiencia. No se crean registros comerciales ni se envían mensajes o generan cargos.</p></div>
        <div class="demo-stage {{ $product === 'fidelizacion' ? 'demo-stage--loyalty' : '' }}">
            <section class="demo-experience {{ $product === 'fidelizacion' ? 'demo-experience--loyalty' : '' }}" aria-label="Experiencia de {{ $demo['title'] }}">
            @if($product === 'fidelizacion')
                <div class="demo-loyalty-view loyalty-public">
                    <header class="loyalty-public-heading"><p>Café Las Flores</p><h1>Hola, Mariana</h1><p>Esta es tu tarjeta de fidelización.</p></header>
                    <section class="loyalty-preview loyalty-live-card" style="--loyalty-color:#7c3aed;--loyalty-surface:#faf9fd;--loyalty-ink:#fff;--loyalty-readable:#5b21b6" aria-label="Tu tarjeta">
                        <div class="loyalty-card-visit-cta-slot"><div class="loyalty-card-visit-cta"><button type="button" class="btn btn-brand" data-simulate-visit>Solicitar visita</button></div></div>
                        <div class="loyalty-eyebrow">Ciclo 1</div><h2>Tarjeta de Café</h2>
                        <div class="loyalty-preview-meta"><strong>Tus visitas</strong><span data-progress>3 / 8</span></div>
                        <div class="loyalty-circles" aria-label="3 de 8 visitas">
                        @for($i=1;$i<=8;$i++)<span class="loyalty-circle {{ $i <= 3 ? 'is-visited' : '' }} {{ $i % 4 === 0 ? 'is-reward' : '' }}" data-stamp="{{ $i }}" aria-label="Visita {{ $i }}{{ $i <= 3 ? ' registrada' : ' pendiente' }}{{ $i % 4 === 0 ? ', recompensa: Café de cortesía' : '' }}">{{ $i % 4 === 0 ? '★' : $i }}</span>@endfor
                        </div>
                        <div class="loyalty-next-reward" data-demo-next-reward><span aria-hidden="true">★</span><p>Próxima recompensa: <strong>Café de cortesía</strong><br><span data-demo-next-reward-copy>Te falta 1 visita.</span></p></div>
                        <ul class="loyalty-preview-rewards" aria-label="Recompensas de esta tarjeta"><li>Visita 4: Café de cortesía</li><li>Visita 8: Café de cortesía</li></ul>
                    </section>
                    <section class="card loyalty-visit-request" aria-labelledby="demo-visit-title">
                        <h2 id="demo-visit-title" class="loyalty-visit-heading">Tu visita</h2>
                        @include('loyalty.sound-switch')
                        <p class="loyalty-demo-status" data-demo-result role="status" aria-live="polite" hidden></p>
                        <p data-demo-visit-instructions>Solicita tu visita cuando estés en el negocio. Sólo el personal puede acreditarla.</p>
                        <p>En esta demostración, la aprobación se simula automáticamente.</p>
                    </section>
                    <section class="card loyalty-pending-rewards" aria-labelledby="demo-rewards-title"><h2 id="demo-rewards-title">Tus recompensas obtenidas</h2><p class="muted" data-demo-no-rewards>Aún no tienes recompensas obtenidas.</p><div data-demo-earned-rewards></div></section>
                    <section class="card demo-device-card" data-demo-result-scope><p>Acceso guardado en este navegador hasta 02/05/2027. El navegador puede eliminar sus datos antes.</p><button type="button" class="btn btn-secondary loyalty-device-forget-secondary" data-demo-message="En una tarjeta real, este botón elimina el acceso guardado en este navegador.">Olvidar este dispositivo</button><p class="loyalty-demo-status" data-demo-result role="status" aria-live="polite" hidden></p></section>
                    <p class="loyalty-public-caption">Consulta informativa. El negocio registra tus visitas y realiza los canjes.</p>
                    <dialog class="loyalty-celebration loyalty-public-reward-dialog demo-reward-dialog" data-demo-reward aria-labelledby="demo-reward-title" aria-describedby="demo-reward-description">
                        <div class="loyalty-confetti" data-demo-confetti aria-hidden="true"></div>
                        <div class="demo-reward-content"><span class="loyalty-celebration-icon" aria-hidden="true">★</span><p class="eyebrow">¡Felicidades!</p><h2 id="demo-reward-title">¡Recompensa conseguida!</h2><p id="demo-reward-description" data-demo-reward-description></p><p class="demo-reward-applied">✓ Aplicada con tu visita</p><p class="demo-note">Demostración · entrega simulada</p><button type="button" class="btn-brand" data-close-demo-reward autofocus>Continuar</button></div>
                    </dialog>
                </div>
                <script src="{{ asset('assets/loyalty-sound.js') }}" data-sound-scope="demo:fidelizacion" defer></script>
            @elseif($product === 'agenda')
                <p class="eyebrow">Barbería Acerca</p><h2>Reserva tu próxima visita</h2>
                <form data-demo-booking><label>Servicio<select name="service"><option value="corte">Corte de cabello · 30 min</option><option value="barba">Corte y barba · 60 min</option></select></label><label>Día<select name="day"><option value="hoy">Hoy</option><option value="manana">Mañana</option></select></label><fieldset><legend>Horarios con personal disponible</legend><div data-demo-slots></div></fieldset><div data-demo-professionals></div><button class="btn-brand" type="submit">Confirmar cita de ejemplo</button></form>
            @elseif($product === 'micrositio')
                <x-landing.icon name="coffee" /><h2>Café Las Flores</h2><p>Café de especialidad, pan recién hecho y un lugar para compartir.</p><p>Lunes a sábado · 8:00 a 20:00</p><p>Dirección ilustrativa · Guadalajara</p><nav class="demo-links"><a href="{{ route('demo.product', 'menu') }}">Consultar menú →</a><a href="{{ route('demo.product', 'fidelizacion') }}">Mi tarjeta de fidelización →</a><a href="{{ route('demo.product', 'agenda') }}">Reservar una visita →</a><button type="button" data-demo-message="Aquí se abriría el contacto del negocio. Esta demostración no envía mensajes.">Contactar al negocio</button></nav>
            @elseif($product === 'menu' || $product === 'productos')
                <p class="eyebrow">{{ $product === 'menu' ? 'Café Las Flores' : 'Taller Acerca' }}</p><h2>{{ $product === 'menu' ? 'Elige algo delicioso' : 'Objetos hechos para durar' }}</h2>
                <div class="demo-filters" role="group" aria-label="Filtrar catálogo">@foreach($product === 'menu' ? ['Todos','Bebidas','Panadería'] : ['Todos','Cerámica','Textiles'] as $category)<button type="button" data-category="{{ $category }}" aria-pressed="{{ $loop->first ? 'true' : 'false' }}">{{ $category }}</button>@endforeach</div>
                <div class="demo-items">
                @foreach($product === 'menu' ? [['Latte','Bebidas','$65','Espresso y leche cremosa. Disponible con leche de avena.','coffee'],['Café americano','Bebidas','$45','Café de especialidad recién preparado.','coffee'],['Croissant','Panadería','$55','Pan de mantequilla horneado cada mañana. Contiene gluten y lácteos.','gift']] : [['Taza artesanal','Cerámica','$280','Cerámica esmaltada de 300 ml. Cada pieza es única.','coffee'],['Florero','Cerámica','$450','Florero de cerámica de 20 cm, acabado mate.','gift'],['Bolsa de algodón','Textiles','$190','Bolsa reutilizable de algodón, 38 × 42 cm.','gift']] as [$title,$category,$price,$description,$icon])
                    <article data-item-category="{{ $category }}"><div class="demo-item-art"><x-landing.icon :name="$icon" /></div><h3>{{ $title }}</h3><p>{{ $price }} MXN · Precio ilustrativo</p><details><summary>Ver detalles</summary><p>{{ $description }}</p>@if($product === 'productos')<button type="button" data-demo-message="Consulta simulada. En tu ficha real, el cliente puede contactar al negocio para preguntar por este producto.">Consultar producto</button>@endif</details></article>
                @endforeach
                </div>
            @elseif($product === 'smartlinks')
                <p class="eyebrow">Tarjeta NFC / QR · Folio DEMO-001</p><h2>La misma tarjeta. Un nuevo destino.</h2><div class="demo-permanent">Enlace permanente de ejemplo<br><strong>acerca.mx/n/ejemplo</strong></div><label>Destino de la tarjeta<select data-demo-destination><option value="menu">Menú digital</option><option value="fidelizacion">Fidelización</option><option value="resenas">Reseñas</option></select></label><p data-destination-status>La tarjeta está asociada al menú digital.</p><a class="btn-brand" data-open-destination href="{{ route('demo.product', 'menu') }}">Simular lectura de tarjeta →</a><p>Esta tarjeta es ilustrativa: no modifica folios ni asociaciones reales.</p>
            @else
                <p class="eyebrow">Café Las Flores</p><h2>Tu opinión nos ayuda a mejorar</h2><p>Así comienza el recorrido cuando un cliente escanea tu QR.</p><button class="btn-brand" type="button" data-demo-message="En un negocio real, este botón abre su página de reseñas en Google. Aquí termina la simulación: no se publica ninguna opinión.">Simular apertura de reseñas →</button>
            @endif
                @if($product !== 'fidelizacion')<div class="demo-result" role="status" aria-live="polite" data-demo-result hidden></div>@endif
                <noscript><p>Activa JavaScript para probar las acciones simuladas. Puedes seguir explorando la información y los demás productos.</p></noscript>
            </section>
            <aside class="demo-guide"><p class="eyebrow">Pruébalo a tu ritmo</p><h2>Imagina esta experiencia en tu negocio</h2><p>{{ $product === 'fidelizacion' ? 'Comienza con 3 visitas. Simula la cuarta para descubrir cómo se aplica el primer premio.' : 'Explora los controles y descubre el recorrido de tus clientes desde su celular.' }}</p><button type="button" class="btn-ghost" data-demo-reset>Reiniciar demostración</button><a class="btn-brand" href="{{ route('landing', ['service' => $demo['service']]) }}#contact-form">Quiero esto para mi negocio →</a><p class="demo-note">Los cambios de esta demo solo duran mientras tengas esta página abierta.</p></aside>
        </div>
        <nav class="demo-more" aria-label="Otras demostraciones">@foreach($catalog as $slug => $item)<a href="{{ route('demo.product', $slug) }}" @if($slug === $product) aria-current="page" @endif>{{ $item['title'] }}</a>@endforeach</nav>
    </main>
</div>
<script src="{{ asset('assets/landing/product-demos.js') }}?v={{ filemtime(public_path('assets/landing/product-demos.js')) }}" defer></script>
@endsection
