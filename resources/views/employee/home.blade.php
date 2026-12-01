@extends('layouts.employee')
@section('title', 'Mi espacio laboral')
@section('content')
<div class="employee-heading"><div><p class="employee-eyebrow">MI ESPACIO LABORAL</p><h1>Hola, {{ auth()->user()->name }}</h1><p>Consulta tu perfil y administra la seguridad de tu cuenta.</p></div></div>
<section class="employee-identity" aria-label="Organización y acceso">
    <span class="employee-avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr(auth()->user()->name, 0, 1)) }}</span>
    <div><p class="employee-eyebrow">ORGANIZACIÓN ACTUAL</p><h2>{{ $grant->organization->name }}</h2><p>Acceso personal · <strong>{{ \App\Models\EmployeeAccessGrant::LABELS[$grant->status] }}</strong></p></div>
    <a class="btn btn-secondary" href="{{ route('employee.organizations') }}">Cambiar organización</a>
</section>
@if($grant->status === 'historical')<div class="employee-message">Tu acceso es histórico y está limitado a la consulta de tu perfil. Las consultas disponibles dependen de las funciones habilitadas para tu organización.</div>@endif
@if(config('attendance.portal_enabled',false) === true && \App\Attendance\LaborPolicy::enabled())
<x-labor.notice title="Mi expediente">
<p>Consulta tus relaciones laborales y revisa las asociaciones con tu cuenta. La organización seleccionada determina qué expediente puedes consultar.</p>
<div class="actions"><a class="btn" href="{{ route('employee.labor') }}">Consultar mi expediente</a><a class="btn btn-secondary" href="{{ route('employee.organizations') }}">Seleccionar organización</a></div>
<p class="muted">Aceptar una asociación identifica tu expediente; no constituye recepción de un aviso ni conformidad con un reporte.</p>
</x-labor.notice>
@endif
<div class="employee-grid">
    <section class="card"><span class="employee-section-icon"><x-admin.icon name="users" /></span><h2>Datos de mi cuenta</h2><p class="muted">Información personal de tu cuenta de Acerca.</p><dl class="employee-details"><dt>Nombre</dt><dd>{{ auth()->user()->name }}</dd><dt>Correo electrónico</dt><dd>{{ auth()->user()->email ?: 'Sin correo personal' }}</dd></dl>@if(\App\Identity\IdentitySupport::enabled())<p><a href="{{ route('identity.account') }}">Administrar mi identidad y contacto</a></p>@else<p class="employee-note">Los datos de contacto están disponibles sólo para consulta en esta etapa.</p>@endif</section>
    <section class="card"><span class="employee-section-icon"><x-admin.icon name="lock" /></span><h2>Seguridad</h2><p>Tu contraseña protege el acceso a todas tus organizaciones.</p><p class="muted">Puedes cambiarla con tu contraseña actual. Tu empresa no puede hacerlo por ti.</p><a class="btn" href="{{ route('employee.security') }}">Cambiar mi contraseña</a></section>
</div>
@if(config('attendance.marking_enabled') && \App\Attendance\EmployeeAccessFeature::allows($grant->organization_id))
<section class="employee-availability"><div><h2>Control de asistencia</h2><p>Abre la placa QR del punto autorizado para checar. Desde tu expediente puedes revisar la vinculación de tu navegador, los avisos y tu historial.</p><a href="{{ route('employee.labor') }}">Abrir mi expediente</a>@if(config('notifications.web_push.enabled')) · <a href="{{ url('/laboral-offline/preferences.html#'.$grant->organization_id) }}">Avisos y preferencias</a>@endif</div></section>
@else<section class="employee-availability"><div><h2>Mi perfil</h2><p>El registro de asistencia no está habilitado para esta organización.</p></div></section>@endif
@endsection
