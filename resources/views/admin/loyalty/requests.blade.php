@extends('layouts.admin')
@section('title', 'Solicitudes de visita')
@section('body-class', 'loyalty-requests-page')
@section('subtitle', 'Revisa las visitas antes de acreditarlas')
@section('styles')
<link rel="stylesheet" href="{{ asset('assets/admin/loyalty.css') }}">
<link rel="stylesheet" href="{{ asset('assets/admin/loyalty-requests.css') }}">
@endsection
@section('content')
@if(!$organization)
<section class="card">
    <h2>Selecciona un negocio</h2>
    <form method="GET" action="{{ route('admin.loyalty.requests.index') }}">
        <label for="request-organization">Organización</label>
        <select id="request-organization" name="organization_id" required>
            <option value="">Selecciona</option>
            @foreach($organizations as $item)<option value="{{ $item->id }}">{{ $item->name }}</option>@endforeach
        </select>
        <button type="submit">Ver solicitudes</button>
    </form>
</section>
@else
@php
    $context = ['organization_id' => $organization->id, 'history_page' => request('history_page', 1), 'pending_page' => request('pending_page', 1)];
    $labels = ['pending' => 'Pendiente', 'approved' => 'Aprobada', 'rejected' => 'Rechazada', 'expired' => 'Vencida'];
    $recent = session('loyalty_request_recent');
    $zone = config('acerca.timezone');
@endphp
<div data-loyalty-inbox>
@include('admin.loyalty.inbox-notice')
<div class="page-intro requests-heading">
    <div><h2>{{ $organization->name }}</h2><p>Las solicitudes no suman visitas hasta que las apruebas.</p></div>
    @include('admin.loyalty.navigation')
</div>
<div class="requests-toolbar">
    <p class="muted">Horario de {{ $zone }} · Vigencia: 10 minutos</p>
    <a class="btn btn-secondary" data-inbox-refresh href="{{ route('admin.loyalty.requests.index', $context) }}">Actualizar</a>
</div>
<p data-inbox-status role="status" aria-live="polite">Actualización automática cada 15 segundos.</p>
@if($errors->any())
<x-admin.alert variant="error"><ul>@foreach($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul></x-admin.alert>
@endif
@if($recent && (int) $recent['organization_id'] === $organization->id)
<div data-inbox-confirmation><x-admin.alert variant="warning">
    <strong>Ya existe una visita reciente</strong>
    <p>La solicitud #{{ $recent['request_id'] }} sigue pendiente. Confirma solo si corresponde a otra visita real.</p>
    <form method="POST" action="{{ route('admin.loyalty.requests.approve', ['id' => $recent['request_id']] + $context) }}">
        @csrf
        <input type="hidden" name="confirmed_visit_id" value="{{ $recent['visit_id'] }}">
        <label class="request-check"><input type="checkbox" name="confirm_recent" value="1" required> Confirmo que corresponde a otra visita.</label>
        <div class="actions"><button type="submit">Confirmar otra visita</button><a class="btn btn-secondary" href="{{ route('admin.loyalty.requests.index', $context) }}">Cancelar</a></div>
    </form>
</x-admin.alert></div>
@endif
<div data-inbox-list>@include('admin.loyalty.requests-list')</div>
@if($demoCustomers->isNotEmpty())
<details class="card request-demo">
    <summary>Demostración local · Crear solicitud ficticia</summary>
    <p>Solo datos de prueba autorizados. Crear una solicitud no acredita visitas.</p>
    <form method="POST" action="{{ route('admin.loyalty.requests.demo', $context) }}">
        @csrf
        <input type="hidden" name="idempotency_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
        <label for="demo-customer">Consumidor ficticio</label>
        <select id="demo-customer" name="customer_id" required>
            @foreach($demoCustomers as $customer)<option value="{{ $customer->id }}">{{ $customer->name }}</option>@endforeach
        </select>
        <button type="submit">Crear solicitud demo</button>
    </form>
</details>
@endif
</div>
@endif
@endsection

@push('scripts')<script src="{{ asset('assets/admin/loyalty-inbox.js') }}?v={{ filemtime(public_path('assets/admin/loyalty-inbox.js')) }}" defer></script>@endpush
