@extends('layouts.admin')
@section('title', 'Empresa')
@section('subtitle', 'Configuración administrativa')
@section('content')
<div class="company-hub">
<nav class="company-sections" aria-label="Secciones de Empresa">
@foreach(['empresa'=>'Datos','usuarios'=>'Usuarios y acceso','legal'=>'Legal','privacidad'=>'Privacidad','notificaciones'=>'Notificaciones'] as $id=>$label)
<a href="#{{ $id }}">{{ $label }}</a>
@endforeach
</nav>
<div class="company-list">
    <section id="empresa" aria-labelledby="company-data-title">
        <h2 id="company-data-title">Datos de empresa</h2>
        <div><p>El nombre, los datos generales y el contacto de cada negocio se administran en Clientes. El logo, la portada y los colores se editan en Micrositios.</p>
        <div class="company-links"><a href="{{ route('admin.clients.index') }}">Ir a Clientes</a><a href="{{ route('admin.microsites.index') }}">Logo y branding · Ir a Micrositios</a></div></div>
    </section>
    <section id="usuarios" aria-labelledby="company-users-title">
        <h2 id="company-users-title">Usuarios y acceso</h2>
        <div><p>Elige un cliente y abre Acceso para administrar usuarios, roles y recuperación de acceso. Consulta los enlaces de primer acceso en Invitaciones.</p>
        <div class="company-links"><a href="{{ route('admin.clients.index') }}">Elegir cliente</a><a href="{{ route('admin.operations.activations') }}">Invitaciones</a></div></div>
    </section>
    <section id="legal" aria-labelledby="company-legal-title">
        <h2 id="company-legal-title">Legal</h2>
        <div><p>Documentos y versiones globales: aviso de privacidad, términos, pagos, cancelaciones y cookies.</p>
        <a href="{{ route('admin.legal.index') }}">Administrar documentos</a></div>
    </section>
    <section id="privacidad" aria-labelledby="company-privacy-title">
        <h2 id="company-privacy-title">Privacidad</h2>
        <div><p>Gestiona las solicitudes ARCO. Los documentos y solicitudes específicos de un negocio también se consultan desde Privacidad en su ficha de cliente.</p>
        <a href="{{ route('admin.privacy-management.index') }}">Solicitudes ARCO</a></div>
    </section>
    <section id="notificaciones" aria-labelledby="company-notifications-title">
        <h2 id="company-notifications-title">Notificaciones</h2>
        <div><dl class="company-channels">
            @foreach(['Email'=>'notifications.email_enabled','Avisos internos'=>'notifications.internal_enabled','Telegram'=>'notifications.telegram.enabled'] as $label=>$key)
            <div><dt>{{ $label }}</dt><dd>{{ config($key) ? 'Habilitado' : 'Deshabilitado' }}</dd></div>
            @endforeach
        </dl><p class="muted">Habilitado indica configuración; no confirma entrega de mensajes. Para cambiar los canales, contacta al responsable técnico de ACERCA.</p></div>
    </section>
</div>
</div>
@endsection
