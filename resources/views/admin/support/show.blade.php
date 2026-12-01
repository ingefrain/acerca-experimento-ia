@extends('layouts.admin')
@section('title', 'Solicitud de soporte')
@section('body-class', 'support-screen')
@section('styles')<link rel="stylesheet" href="{{ asset('assets/admin/support.css') }}?v={{ filemtime(public_path('assets/admin/support.css')) }}">@endsection
@section('content')
<div class="support-page"><div class="page-intro"><h2>Solicitud de soporte</h2><a class="btn btn-secondary" href="{{ route('admin.support.index') }}">Volver a soporte</a></div>
<section class="card"><p class="support-folio">Folio {{ $support->folio }}</p><h2>{{ $support->subject }}</h2><span class="badge">{{ \App\Models\SupportRequest::STATUSES[$support->status] }}</span>
<dl class="support-identity"><div><dt>Negocio</dt><dd>{{ $support->organization->name }}</dd></div><div><dt>Solicitante</dt><dd>{{ $support->user->name }}</dd></div><div><dt>Contacto</dt><dd>{{ $support->contact_email ?: 'Sin correo disponible' }}</dd></div><div><dt>Fecha</dt><dd>{{ $support->created_at->setTimezone(config('acerca.timezone'))->format('d/m/Y H:i') }}</dd></div><div><dt>Tipo</dt><dd>{{ \App\Models\SupportRequest::TYPES[$support->type] }}</dd></div><div><dt>Área</dt><dd>{{ \App\Models\SupportRequest::AREAS[$support->area] }}</dd></div></dl>
<h3>Descripción</h3><p class="support-description">{{ $support->description }}</p>
<details><summary>Contexto de la solicitud</summary><p>Origen: {{ $support->origin_path }}</p><p>Plan de referencia: {{ $support->commercial_context['plan'] ?? 'Sin contratación vigente' }}</p><p>Soluciones: {{ implode(', ', $support->commercial_context['solutions'] ?? []) ?: 'Sin soluciones registradas' }}</p></details>
@can('update', $support)<form method="POST" action="{{ route('admin.support.status', $support->folio) }}" class="support-form">@csrf @method('PATCH')<label for="support-status">Estado de atención<select id="support-status" name="status">@foreach(\App\Models\SupportRequest::STATUSES as $key=>$label)<option value="{{ $key }}" @selected($support->status===$key)>{{ $label }}</option>@endforeach</select></label>@error('status')<p role="alert">{{ $message }}</p>@enderror<button class="btn" type="submit">Actualizar estado</button></form>@endcan
</section></div>
@endsection
