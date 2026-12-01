@extends('layouts.public')
@section('styles')
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('assets/landing/landing.css') }}?v={{ filemtime(public_path('assets/landing/landing.css')) }}">
@endsection
@section('content')
<div class="landing">
    <header class="site-header"><div class="container header-inner">
        <a class="brand" href="#inicio" aria-label="ACERCA, ir al inicio"><img src="{{ asset('assets/brand/logo-acerca.png') }}" alt="ACERCA"></a>
        <nav class="desktop-nav" aria-label="Navegación principal"><a href="#inicio">Inicio</a><a href="#soluciones">Soluciones</a><a href="#como-funciona">Cómo funciona</a><a href="#para-quien">Para quién</a><a href="#demo">Demo</a><a href="#contacto">Contacto</a></nav>
        <a class="btn-brand header-cta" href="#contacto">Quiero conectar mi negocio <x-landing.icon name="arrow" /></a>
        <button class="menu-toggle" type="button" aria-expanded="false" aria-controls="mobile-menu" aria-label="Abrir menú"><x-landing.icon name="menu" /></button>
    </div><nav class="mobile-menu" id="mobile-menu" aria-label="Navegación móvil" hidden><a href="#inicio">Inicio</a><a href="#soluciones">Soluciones</a><a href="#como-funciona">Cómo funciona</a><a href="#para-quien">Para quién</a><a href="#demo">Demo</a><a href="#contacto">Contacto</a><a href="{{ route('login') }}">Iniciar sesión</a></nav></header>
    <main>
        <section class="hero section-pad" id="inicio"><div class="container hero-grid"><div class="hero-copy rise">
            <span class="chip"><span class="chip-dot"></span>NFC · QR · Experiencias digitales</span>
            <h1>Acerca tu negocio a <span class="text-gradient-brand">tus clientes</span></h1>
            <p>Conecta tus espacios físicos con experiencias digitales mediante NFC y QR.</p><p>Reseñas, menús, micrositios, agenda, WhatsApp y más, desde un solo punto de conexión.</p>
            <div class="hero-actions"><a class="btn-brand" href="#contacto">Quiero conectar mi negocio <x-landing.icon name="arrow" /></a><a class="btn-ghost" href="#como-funciona">Ver cómo funciona <x-landing.icon name="arrow" /></a></div>
        </div><div class="hero-visual rise" aria-label="Ejemplo de experiencia móvil para Café Las Flores"><div class="hero-orbit orbit-one"></div><div class="hero-orbit orbit-two"></div><div class="phone"><div class="phone-speaker"></div><div class="phone-cover">✦</div><div class="phone-body"><span class="phone-avatar">☕</span><strong>Café Las Flores</strong><small>¿Qué quieres hacer hoy?</small><span class="phone-link"><x-landing.icon name="star" /> Dejar una reseña <x-landing.icon name="chevron" /></span><span class="phone-link"><x-landing.icon name="menu-book" /> Ver el menú <x-landing.icon name="chevron" /></span><span class="phone-link"><x-landing.icon name="calendar" /> Reservar una mesa <x-landing.icon name="chevron" /></span><span class="phone-link"><x-landing.icon name="message" /> Escribir por WhatsApp <x-landing.icon name="chevron" /></span></div></div><span class="float-chip float-nfc"><x-landing.icon name="sparkles" /> NFC activo</span><span class="float-chip float-qr"><x-landing.icon name="scan" /> Escanea y conecta</span></div></div></section>
        <section class="section-pad section-white" id="como-funciona"><div class="container"><div class="section-heading"><p class="eyebrow text-gradient-brand">Cómo funciona</p><h2>Tan sencillo como acercar tu celular</h2></div><div class="grid three steps-grid">
            @foreach ([['scan','Acerca','Acerca tu teléfono a una placa NFC o escanea el QR.'],['link','Conecta','Se abre automáticamente la experiencia digital.'],['hand','Interactúa','Consulta, reserva, escribe, deja una reseña o visita el menú.']] as [$icon,$title,$description])<article class="card-soft step-card"><span class="step-number">0{{ $loop->iteration }}</span><span class="icon-tile"><x-landing.icon :name="$icon" /></span><h3>{{ $title }}</h3><p>{{ $description }}</p></article>@endforeach
        </div></div></section>
        <section class="section-pad" id="soluciones"><div class="container"><div class="section-heading"><p class="eyebrow text-gradient-brand">Soluciones</p><h2>Una sola tecnología, muchas posibilidades</h2></div><div class="grid three solutions-grid">
            @foreach ([['star','Reseñas','Lleva a tus clientes directamente a Google Reviews.'],['menu-book','Menús digitales','Tu menú siempre disponible con un solo toque.'],['globe','Micrositios','Todos tus enlaces, información y contactos en un solo lugar.'],['calendar','Agenda','Permite reservar citas desde el celular.'],['message','WhatsApp','Abre una conversación directa con tu negocio.'],['monitor','Página web','Convierte tu presencia digital en algo profesional y accesible.']] as [$icon,$title,$description])<article class="card-soft solution-card"><span class="icon-tile"><x-landing.icon :name="$icon" /></span><h3>{{ $title }}</h3><p>{{ $description }}</p></article>@endforeach
        </div></div></section>
        <section class="section-pad section-white" id="demo"><div class="container"><div class="section-heading"><p class="eyebrow text-gradient-brand">Demostraciones</p><h2>Prueba lo que ACERCA puede hacer por tu negocio</h2><p>Elige un producto y explora una experiencia con datos de ejemplo.</p></div><div class="grid three">
            @foreach(config('product_demos') as $slug => $demo)
            <article class="card-soft solution-card"><span class="icon-tile"><x-landing.icon :name="$demo['icon']" /></span><h3>{{ $demo['title'] }}</h3><p>{{ $demo['description'] }}</p><a class="btn-ghost" href="{{ route('demo.product', $slug) }}">{{ $demo['action'] }} <x-landing.icon name="arrow" /></a></article>
            @endforeach
        </div><div class="center-action"><a class="btn-ghost" href="{{ route('demo.cafe') }}">Explorar Café Acerca <x-landing.icon name="arrow" /></a></div></div></section>
        <section class="section-pad" id="smart-link"><div class="container split-grid"><div><p class="eyebrow text-gradient-brand">Smart link</p><h2>El destino puede cambiar sin cambiar la placa.</h2><p class="lead">Cambias el destino desde la plataforma sin reprogramar físicamente el NFC.</p><div class="flow"><span>NFC / QR</span><x-landing.icon name="arrow" /><span>URL ACERCA</span><x-landing.icon name="arrow" /><span>Destino editable</span></div></div><div class="card-soft destination-card"><div class="destination-row"><span>Hoy</span><strong>Reseñas</strong><x-landing.icon name="star" /></div><div class="destination-row"><span>Mañana</span><strong>Menú</strong><x-landing.icon name="menu-book" /></div><div class="destination-row"><span>Después</span><strong>Agenda</strong><x-landing.icon name="calendar" /></div><p>La misma placa, siempre en el mismo lugar.</p></div></div></section>
        <section class="section-pad section-white" id="beneficios"><div class="container"><div class="section-heading"><p class="eyebrow text-gradient-brand">Beneficios</p><h2>Tecnología que trabaja para tu negocio</h2></div><div class="grid three benefits-grid">@foreach ([['star','Más reseñas','Un camino directo y sin fricción.'],['hand','Más interacción','Tus clientes hacen más con un solo toque.'],['sparkles','Menos fricción','Nada que descargar ni buscar.'],['refresh','Información actualizada','Cambias el contenido cuando quieras.'],['message','Más contactos','Convierte visitas en conversaciones.'],['chart','Métricas de uso','Sabes qué usan tus clientes y cuándo.']] as [$icon,$title,$description])<article class="benefit"><span class="icon-tile"><x-landing.icon :name="$icon" /></span><div><h3>{{ $title }}</h3><p>{{ $description }}</p></div></article>@endforeach</div></div></section>
        <section class="section-pad" id="para-quien"><div class="container"><div class="section-heading"><p class="eyebrow text-gradient-brand">Para quién</p><h2>Pensado para negocios reales</h2></div><div class="audience-list">@foreach (['Restaurantes','Cafeterías','Barberías','Salones','Consultorios','Tiendas','Galerías','Artesanías'] as $business)<span class="chip">{{ $business }}</span>@endforeach</div></div></section>
        <section class="section-pad section-white loyalty-showcase" id="fidelizacion" aria-labelledby="loyalty-showcase-title">
            <div class="container split-grid">
                <div>
                    <p class="eyebrow text-gradient-brand">Fidelización</p>
                    <h2 id="loyalty-showcase-title">Haz que cada visita cuente.</h2>
                    <p class="lead">Convierte visitas en motivos para volver. Una tarjeta digital, recompensas claras y clientes más cerca de tu negocio.</p>
                    <ul class="loyalty-showcase-benefits">
                        <li><x-landing.icon name="phone" />Tu tarjeta siempre en el celular</li>
                        <li><x-landing.icon name="people" />Visitas confirmadas por tu equipo</li>
                        <li><x-landing.icon name="gift" />Recompensas aplicadas al instante</li>
                    </ul>
                    <a class="btn-brand" href="#contacto">Quiero fidelizar a mis clientes <x-landing.icon name="arrow" /></a>
                </div>
                <figure class="loyalty-showcase-example">
                    <div class="loyalty-example-card">
                        <x-landing.icon name="coffee" class="loyalty-example-logo" />
                        <p class="loyalty-example-business">CAFÉ LAS FLORES</p>
                        <h3>Cada visita te acerca a un premio</h3>
                        <p class="loyalty-example-member">Mariana · Tarjeta de fidelización</p>
                        <ol class="loyalty-example-stamps" aria-label="4 de 8 visitas completadas; recompensa recibida en la visita 4 y pendiente en la visita 8">
                            @for($visit = 1; $visit <= 8; $visit++)
                                <li aria-label="Visita {{ $visit }}: {{ $visit <= 4 ? 'completada' : 'pendiente' }}{{ $visit % 4 === 0 ? ', con recompensa' : '' }}">
                                    <span class="loyalty-example-stamp {{ $visit <= 4 ? 'is-complete' : '' }}" aria-hidden="true">
                                        @if($visit % 4 === 0)<x-landing.icon name="star" />@elseif($visit <= 4)<x-landing.icon name="check" />@endif
                                    </span>
                                    <span class="loyalty-example-number" aria-hidden="true">{{ $visit }}</span>
                                </li>
                            @endfor
                        </ol>
                        <strong class="loyalty-example-progress">4 de 8 visitas</strong>
                        <p class="loyalty-example-prize">Premio de la visita 4: un café de cortesía</p>
                        <div class="loyalty-example-received"><span><x-landing.icon name="check" /></span><div><strong>¡Recompensa recibida!</strong><p>Un café de cortesía en tu visita 4</p></div></div>
                    </div>
                    <figcaption>Ejemplo ilustrativo</figcaption>
                </figure>
            </div>
        </section>
        <section class="section-pad section-white" id="agenda"><div class="container split-grid"><div><p class="eyebrow text-gradient-brand">Agenda</p><h2>También podemos ayudarte a llenar tu agenda</h2><p class="lead">Tus clientes podrán elegir servicio, profesional, día y horario desde el celular.</p><a class="btn-brand" href="#contacto">Quiero conectar mi negocio <x-landing.icon name="arrow" /></a></div><div class="card-soft booking-card"><p class="eyebrow">Reservar cita</p><div class="booking-field"><small>Servicio</small><strong>Corte + barba</strong></div><div class="booking-field"><small>Profesional</small><strong>Diego</strong></div><small>Fecha</small><div class="booking-options"><span>Lun 8</span><span class="selected">Mar 9</span><span>Mié 10</span><span>Jue 11</span></div><small>Hora</small><div class="booking-options"><span>10:00</span><span>11:30</span><span class="selected">13:00</span><span>17:00</span></div><span class="btn-brand booking-confirm">Confirmar</span></div></div></section>
        <section class="section-pad" id="analitica"><div class="container"><div class="section-heading"><p class="eyebrow text-gradient-brand">Analítica</p><h2>Conoce cómo interactúan tus clientes</h2><p>Visitas, toques NFC, escaneos QR e interacciones, en un panel sencillo.</p></div><div class="analytics-grid"><div class="card-soft analytics-overview"><div class="metrics"><div><small>Visitas</small><strong>1,248</strong></div><div><small>Toques NFC</small><strong>836</strong></div><div><small>Escaneos QR</small><strong>412</strong></div><div><small>Interacciones</small><strong>67%</strong></div></div><div class="bars" aria-label="Gráfica ilustrativa de visitas"><span style="height:38%"></span><span style="height:52%"></span><span style="height:46%"></span><span style="height:70%"></span><span style="height:62%"></span><span style="height:88%"></span><span style="height:76%"></span></div></div><div class="card-soft recent-card"><h3>Accesos recientes</h3><p><strong>Menú · Mesa 4</strong><small>Hace 2 min</small></p><p><strong>Reseña · Mostrador</strong><small>Hace 18 min</small></p><p><strong>WhatsApp · Tarjeta</strong><small>Hoy 11:40</small></p><p><strong>Micrositio · Recepción</strong><small>Hoy 10:12</small></p></div></div></div></section>
        <section class="section-pad section-white" id="crecimiento"><div class="container"><div class="section-heading"><p class="eyebrow text-gradient-brand">Crecimiento</p><h2>Empieza con una reseña. Crece con ACERCA.</h2><p>Comienza con algo simple y añade nuevos servicios cuando tu negocio lo necesite.</p></div><div class="growth-path">@foreach (['Reseñas','Micrositio','Menú','Agenda','Web','WhatsApp IA'] as $step)<span class="growth-pill {{ $loop->first ? 'first' : '' }}">{{ $step }}</span>@if (!$loop->last)<x-landing.icon name="arrow" />@endif @endforeach</div></div></section>
        <section class="section-pad" id="contacto"><div class="container"><div class="final-cta bg-gradient-brand"><h2>Haz que tu negocio esté más cerca de tus clientes.</h2><p>Empieza con NFC y QR. Crece con herramientas digitales diseñadas para tu negocio.</p><div class="cta-actions"><a class="btn-white" href="#contact-form">Quiero comenzar <x-landing.icon name="arrow" /></a><a class="btn-outline" href="#contact-form">Solicitar información</a></div></div>@include('partials.contact-form')</div></section>
    </main>
    <footer class="site-footer"><div class="container footer-main"><div><a class="brand" href="#inicio"><img src="{{ asset('assets/brand/logo-acerca.png') }}" alt="ACERCA"></a><p>Más cerca de lo que importa.</p><p class="location"><x-landing.icon name="pin" /> Guadalajara, Jalisco · México</p></div><nav aria-label="Navegación del pie"><a href="#inicio">Inicio</a><a href="#soluciones">Soluciones</a><a href="#como-funciona">Cómo funciona</a><a href="#demo">Demo</a><a href="#contacto">Contacto</a></nav></div><div class="copyright">© {{ date('Y') }} ACERCA. Todos los derechos reservados.</div></footer>
</div>
<script>
(() => {
    const toggle = document.querySelector('.menu-toggle');
    const menu = document.getElementById('mobile-menu');
    if (!toggle || !menu) return;
    const close = () => { menu.hidden = true; toggle.setAttribute('aria-expanded', 'false'); toggle.setAttribute('aria-label', 'Abrir menú'); };
    toggle.addEventListener('click', () => { const open = toggle.getAttribute('aria-expanded') !== 'true'; menu.hidden = !open; toggle.setAttribute('aria-expanded', String(open)); toggle.setAttribute('aria-label', open ? 'Cerrar menú' : 'Abrir menú'); });
    menu.querySelectorAll('a').forEach(link => link.addEventListener('click', close));
    document.addEventListener('keydown', event => { if (event.key === 'Escape') close(); });
    window.matchMedia('(min-width: 961px)').addEventListener('change', close);
})();
</script>
@endsection
