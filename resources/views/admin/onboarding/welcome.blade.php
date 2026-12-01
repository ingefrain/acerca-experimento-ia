@extends('layouts.admin')
@section('title', 'Bienvenido a ACERCA')
@section('subtitle', 'Un buen comienzo para tu negocio')
@section('styles')<link rel="stylesheet" href="{{ asset('assets/admin/welcome.css') }}?v={{ filemtime(public_path('assets/admin/welcome.css')) }}"><link rel="stylesheet" href="{{ asset('assets/admin/client-readiness.css') }}?v={{ filemtime(public_path('assets/admin/client-readiness.css')) }}">@endsection
@section('content')
<div class="card welcome-card"><p class="eyebrow">HOLA, {{ mb_strtoupper(auth()->user()->name) }}</p><h2>Bienvenido a ACERCA</h2><p>Este es el espacio de <strong>{{ $organization->name }}</strong>. Aquí puedes configurar y poner en marcha los servicios disponibles para tu negocio.</p></div>
<x-admin.client-readiness :readiness="$readiness" />
<div class="card welcome-card welcome-card-next"><h2>Continúa a tu dashboard</h2><p class="muted">Podrás volver a consultar la configuración desde el panel.</p><form method="POST" action="{{ route('admin.welcome.complete') }}">
@formStart(hash('sha256', (route('admin.welcome.complete')).'|resources/views/admin/onboarding/welcome.blade.php:0'))
@csrf<button type="submit">Ir a mi dashboard</button></form></div>
<nav class="welcome-actions" aria-label="Plan y soporte">
<a class="btn" href="{{ route('admin.subscription') }}">Consultar mi plan</a>
@can('viewAny', \App\Models\SupportRequest::class)
<a class="btn btn-secondary" href="{{ route('admin.support.index', ['origin' => 'welcome']) }}"><x-admin.icon name="info" />Contactar a ACERCA</a>
@endcan
</nav>
@endsection

