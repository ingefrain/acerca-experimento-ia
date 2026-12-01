@extends('layouts.admin')
@section('title', 'Mi cuenta · Privacidad y datos')
@section('content')
<nav class="company-return" aria-label="Cuenta personal"><a href="{{ route('admin.account') }}">← Volver a Mi cuenta</a></nav>
@error('document')<x-admin.alert variant="error">{{ $message }}</x-admin.alert>@enderror
<div class="card"><h2>Mis datos básicos</h2><p>{{ auth()->user()->name }} · {{ auth()->user()->email }}</p><p>{{ $organization?->name ?? 'Cuenta ACERCA' }}</p></div>
<div class="card"><h2>Documentos vigentes</h2>
@foreach(collect(array_merge(array_values($globalDocuments), array_values($currentDocuments)))->filter()->unique('id') as $document)
<p><a href="{{ $document->publicUrl() }}" target="_blank" rel="noopener">{{ $document->title }} · versión {{ $document->version }}</a> · {{ $document->organization_id ? 'Negocio' : 'ACERCA' }}</p>
@if($document->type==='terms')
@if($acceptedIds->contains($document->id))<p>Esta versión de términos tiene una aceptación registrada.</p>
@elseif(!auth()->user()->isCommercialExecutive())<form method="POST" action="{{ route('admin.privacy.accept', $document) }}">
@formStart('legal-accept-'.$document->id) @csrf
<label><input type="checkbox" name="confirm" value="1" required @fieldAttributes('confirm', false)> He leído y acepto estos términos, versión {{ $document->version }}.</label><button type="submit">Registrar aceptación de términos</button></form>@endif
@endif
@endforeach
<p class="muted">Leer el aviso de privacidad no equivale a aceptar un contrato ni a consentir finalidades opcionales. La aceptación de términos se registra sólo al confirmarla.</p>
</div>
@if(!auth()->user()->isCommercialExecutive())
<section class="card"><h2>Solicitar el ejercicio de derechos ARCO</h2>
<form method="POST" action="{{ route('admin.privacy.store') }}">
@formStart('privacy-request-new') @csrf
<label>Responsable destinatario *<select name="target" required @fieldAttributes('target', false)><option value="acerca">ACERCA · datos de mi cuenta</option>@if($organization)<option value="organization" @selected($formState->old('target')==='organization')>{{ $organization->name }} · datos tratados por el negocio</option>@endif</select>@fieldError('target')</label>
<label>Derecho que deseas ejercer *<select name="type" required @fieldAttributes('type', false)>@foreach(\App\Models\PrivacyRequest::TYPES as $value=>$label)<option value="{{ $value }}" @selected($formState->old('type')===$value)>{{ $label }}</option>@endforeach</select>@fieldError('type')</label>
<label>Descripción *<textarea name="description" maxlength="3000" rows="5" required @fieldAttributes('description', false)>{{ $formState->old('description') }}</textarea>@fieldError('description')</label>
<p class="muted">Describe lo necesario para atender la solicitud. No escribas contraseñas, datos de tarjeta ni documentos de identidad. Se coordinará la verificación por un canal adecuado. Enviar la solicitud no elimina datos.</p>
<x-privacy-notice />
<button type="submit">Enviar solicitud</button>
</form></section>
@endif
<h2>Mis solicitudes</h2>@include('admin.privacy.request-list', ['manage'=>false])
@if(!auth()->user()->isCommercialExecutive())
<section class="card"><h2>Cerrar mi cuenta</h2><p>Se desactivará tu acceso a todas tus organizaciones. Esto no cancela suscripciones ni elimina cargos, pagos o el historial que deba conservarse.</p>
<p>Para dejar de renovar, solicita primero la cancelación desde <a href="{{ route('admin.subscription') }}">Mi plan</a>. Para solicitar cancelación de datos personales, utiliza el formulario ARCO.</p>
<form method="POST" action="{{ route('admin.privacy.close') }}" data-confirm="¿Cerrar tu cuenta y desactivar todo tu acceso? Las suscripciones se gestionan por separado.">
@formStart('account-close') @csrf
<label>Contraseña actual *<input name="password" type="password" autocomplete="current-password" required @fieldAttributes('password', false)>@fieldError('password')</label>
<label><input name="confirm" type="checkbox" value="1" required @fieldAttributes('confirm', false)> Entiendo que se desactivará mi acceso y se conservarán los registros necesarios.</label>@fieldError('confirm')
<button type="submit" class="btn-secondary">Cerrar cuenta</button></form></section>
@endif
@endsection
