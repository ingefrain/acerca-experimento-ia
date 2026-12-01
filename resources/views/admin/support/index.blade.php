@extends('layouts.admin')
@section('title', 'Contacto y soporte')
@section('body-class', 'support-screen')
@section('styles')<link rel="stylesheet" href="{{ asset('assets/admin/support.css') }}?v={{ filemtime(public_path('assets/admin/support.css')) }}">@endsection
@section('content')
<div class="support-page">
<div class="page-intro"><div><h2>Contacto y soporte</h2><p>Envía tu solicitud y consulta su estado desde ACERCA.</p></div></div>
@can('create', \App\Models\SupportRequest::class)
<section class="card"><h2>Nueva solicitud</h2>
<dl class="support-identity"><div><dt>Negocio</dt><dd>{{ $organization->name }}</dd></div><div><dt>Solicitante</dt><dd>{{ auth()->user()->name }}</dd></div><div><dt>Correo de contacto</dt><dd>{{ auth()->user()->email }}</dd></div></dl>
<p class="muted">Usaremos estos datos para atenderte. No incluyas contraseñas, tokens ni datos de tarjetas.</p>
<form action="{{ route('admin.support.store') }}" method="POST" class="support-form">
@csrf
<input type="hidden" name="submission_token" value="{{ $submissionToken }}"><input type="hidden" name="origin" value="{{ $origin }}">
@if($errors->any())<x-admin.alert variant="error"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></x-admin.alert>@endif
<div class="support-selects"><label for="support-type">Tipo de solicitud *<select id="support-type" name="type" required>@foreach(\App\Models\SupportRequest::TYPES as $key=>$label)<option value="{{ $key }}" @selected(old('type')===$key)>{{ $label }}</option>@endforeach</select></label>
<label for="support-area">Área relacionada *<select id="support-area" name="area" required>@foreach(\App\Models\SupportRequest::AREAS as $key=>$label)<option value="{{ $key }}" @selected(old('area')===$key)>{{ $label }}</option>@endforeach</select></label></div>
<label for="support-subject">Asunto *<input id="support-subject" name="subject" maxlength="160" required value="{{ old('subject') }}"></label>
<label for="support-description">Descripción detallada *<textarea id="support-description" name="description" rows="6" minlength="10" maxlength="5000" required aria-describedby="support-help">{{ old('description') }}</textarea></label>
<p class="muted" id="support-help">Describe qué ocurrió y qué necesitas. Máximo 5,000 caracteres. Sin archivos adjuntos.</p>
<button class="btn" type="submit">Enviar solicitud</button>
<p class="muted">Tu solicitud se conserva aunque el correo de confirmación no llegue.</p>
</form></section>
@endcan
<section class="card"><h2>{{ auth()->user()->is_super_admin ? 'Solicitudes recibidas' : 'Solicitudes anteriores' }}</h2>
@if(!auth()->user()->is_super_admin)<p class="muted">{{ app(\App\Tenancy\OrganizationContext::class)->role === 'organization_admin' ? 'Como administrador puedes consultar las solicitudes de tu negocio.' : 'Aquí aparecen sólo las solicitudes enviadas por ti.' }}</p>@endif
<div class="support-list">@forelse($requests as $support)<a class="support-row" href="{{ route('admin.support.show', $support->folio) }}"><div><strong>{{ $support->subject }}</strong><small>Folio {{ $support->folio }}</small>@if(auth()->user()->is_super_admin)<small>{{ $support->organization->name }}</small>@endif<small>{{ $support->created_at->setTimezone(config('acerca.timezone'))->format('d/m/Y H:i') }}</small></div><span class="badge">{{ \App\Models\SupportRequest::STATUSES[$support->status] }}</span></a>@empty<p>No hay solicitudes todavía.</p>@endforelse</div>
{{ $requests->links('admin.partials.pagination') }}
</section></div>
@endsection
