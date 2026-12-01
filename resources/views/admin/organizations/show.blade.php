@extends('layouts.admin')
@section('title', $organization->name)
@section('subtitle', 'Configuración y operación del cliente')
@can('commercial-action', 'admin.organizations.show')
    @if($section === 'billing')
    @section('content-page-heading', 'true')
    @section('body-class', 'organization-detail-body')
    @endif
@endcan
@section('styles')
@if($section === 'billing')
<link rel="stylesheet" href="{{ asset('assets/admin/client-billing.css') }}?v={{ filemtime(public_path('assets/admin/client-billing.css')) }}">
@endif
@endsection
@section('content')
<div class="organization-detail organization-detail--{{ $section }}">
@if(session('client_activation_confirmation') === $organization->id && session('client_activation_delivery.actor') === auth()->id())
@include('admin.onboarding.activation-qr')
@endif
@can('commercial-action', 'admin.organizations.show')
@if($section === 'billing')
<nav class="organization-breadcrumb" aria-label="Ruta del cliente">
<a href="{{ route('admin.clients.index') }}">Clientes</a><span aria-hidden="true">›</span><span>{{ $organization->name }}</span><span aria-hidden="true">›</span><strong>{{ ['summary'=>'Resumen','access'=>'Acceso','subscription'=>'Suscripción','billing'=>'Cobranza','followup'=>'Seguimiento','history'=>'Historial','privacy'=>'Privacidad'][$section] }}</strong>
</nav>
<header class="organization-page-heading">
<div><h1>{{ $organization->name }}</h1><p>Configuración y operación del cliente</p></div>
<x-admin.health :status="$health['health']" />
</header>
@endif
@include('admin.operations.client-overview', ['billingPresentation' => $section === 'billing', 'reactivation' => $reactivation ?? ['eligible' => false]])
<section class="card" aria-label="Atribución comercial"><h2>Captación comercial</h2>
<p>Alta administrativa: {{ $organization->creator?->name ?? 'Sin autor registrado' }}</p>
<p>Captación: {{ $organization->acquisition_type === 'vendedor' ? $organization->acquirer->name.($organization->acquirer->is_active ? '' : ' · Cuenta desactivada') : ($organization->acquisition_type === 'directa' ? 'Captación directa' : 'Sin clasificar') }}</p>
@can('internal')
<details><summary>Corregir atribución</summary>
<form method="POST" action="{{ route('admin.organizations.acquisition', $organization) }}">
@formStart('commercial-acquisition-correction') @csrf @method('PATCH')
@include('admin.onboarding.acquisition', ['acquisitionDefault' => $organization->acquired_by])
<label for="acquisition-reason">Motivo de la corrección *</label><textarea id="acquisition-reason" name="reason" required maxlength="2000" @fieldAttributes('reason', true)>{{ $formState->old('reason') }}</textarea>@fieldError('reason')
<button type="submit">Guardar corrección</button>
</form></details>
@endcan
</section>
<x-admin.setup-progress :progress="$progress" :billing="$section === 'billing'" />
<x-admin.client-tabs :organization="$organization" :active="$section" />
@endcan
<section class="client-panel" @if($section!=='summary') hidden @endif aria-label="Resumen">
@can('commercial-action', 'admin.organizations.show')
@include('admin.onboarding.wizard')
@include('admin.operations.client-summary')
@endcan
<div class="page-intro"><div><h2>Datos generales</h2><p>{{ $organization->slug }}</p></div><div class="actions">@can('update', $organization)<x-admin.button :href="route('admin.organizations.edit', $organization)">Editar</x-admin.button>@endcan<x-admin.button variant="secondary" :href="route('admin.organizations.index')">Volver</x-admin.button></div></div>
<div class="card"><dl>
@if($organization->created_by)<dt>Creó la organización</dt><dd>{{ $organization->creator?->name ?? 'Usuario retirado' }}</dd>@endif
@foreach(['slug'=>'Slug','business_type'=>'Tipo de negocio','contact_name'=>'Contacto','phone'=>'Teléfono','email'=>'Correo','address'=>'Dirección'] as $field=>$label)
<dt>{{ $label }}</dt><dd>{{ $organization->$field ?: '—' }}</dd>
@endforeach
<dt>Estado</dt><dd><x-admin.badge :status="$organization->is_active ? 'active' : 'inactive'">{{ $organization->is_active ? 'Activa' : 'Inactiva' }}</x-admin.badge></dd>
</dl></div>


</section>
@can('commercial-action', 'admin.organizations.show')
<section class="client-panel" @if($section!=='access') hidden @endif aria-label="Acceso">@include('admin.onboarding.client-access')</section>
<section class="client-panel" @if($section!=='subscription') hidden @endif aria-label="Suscripción">@include('admin.saas.client-subscription')</section>
<section class="client-panel" @if($section!=='billing') hidden @endif aria-label="Cobranza">@include('admin.saas.client-billing')</section>
<section class="client-panel" @if($section!=='followup') hidden @endif aria-label="Seguimiento">@include('admin.operations.client-followup')</section>
<section class="client-panel" @if($section!=='history') hidden @endif aria-label="Historial">@include('admin.operations.client-timeline')</section>
@can('internal')
<section class="client-panel" @if($section!=='privacy') hidden @endif aria-label="Privacidad"><div class="card"><h2>Privacidad del negocio</h2><p>Documentos propios, fallback ACERCA y solicitudes ARCO dirigidas al negocio.</p><a class="btn" href="{{ route('admin.organization-privacy.index',$organization) }}">Administrar privacidad</a></div>
@include('admin.privacy.request-list',['requests'=>$privacyRequests,'manage'=>true])
</section>
@endcan
@endcan
</div>
@endsection
