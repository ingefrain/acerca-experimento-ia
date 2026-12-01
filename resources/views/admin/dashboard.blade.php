@extends('layouts.admin')
@section('title', 'Dashboard')
@section('subtitle', 'Vista general de ACERCA')
@section('styles')
<link rel="stylesheet" href="{{ asset('assets/admin/dashboard.css') }}?v={{ filemtime(public_path('assets/admin/dashboard.css')) }}">
@endsection
@section('content')
@if(!auth()->user()->is_super_admin)
@include('admin.saas.client-dashboard')
@else
<div class="section-heading"><h2>Operación comercial ACERCA</h2></div><div class="stats-grid">
<x-admin.stat label="Clientes activos" :value="$commercial['active_clients']" icon="building" />
<x-admin.stat label="Suscripciones activas" :value="$commercialCounts->get('active',0)" icon="building" />
<x-admin.stat label="En prueba" :value="$commercialCounts->get('trial',0)" icon="building" />
<x-admin.stat label="Vencidas / pago vencido" :value="$commercialCounts->get('expired',0)+$commercialCounts->get('past_due',0)" icon="building" />
<x-admin.stat label="Suspendidas" :value="$commercialCounts->get('suspended',0)" icon="building" />
<x-admin.stat label="Ingresos del mes" :value="\App\Services\Money::format($commercial['income'])" icon="building" />
<x-admin.stat label="Saldo pendiente" :value="\App\Services\Money::format($commercial['balance'])" icon="building" />
<x-admin.stat label="Cargos por vencer (7 días)" :value="$commercial['upcoming']" icon="calendar" />
<x-admin.stat label="Suscripciones por vencer (7 días)" :value="$commercial['renewals']" icon="calendar" />
</div><p><a class="btn btn-secondary" href="{{ route('admin.clients.index') }}">Clientes</a> <a class="btn btn-secondary" href="{{ route('admin.billing.index') }}">Cobranza</a></p>
<div class="page-intro"><div><h2>Tu espacio de trabajo</h2><p>Consulta los datos principales y continúa administrando tus experiencias.</p></div><x-admin.button :href="route('admin.smart-links.create')"><x-admin.icon name="plus" :size="17" /> Nuevo Smart Link</x-admin.button></div>
<div class="stats-grid">
    <x-admin.stat label="Organizaciones" :value="$counts['organizations']" icon="building" />
    <x-admin.stat label="Smart Links" :value="$counts['smart_links']" icon="link" :accent="true" />
    <x-admin.stat label="Micrositios" :value="$counts['microsites']" icon="globe" />
    <x-admin.stat label="Menús" :value="$counts['menus']" icon="menu" />
    <x-admin.stat label="Leads nuevos" :value="$counts['new_leads']" icon="users" />
</div>
<div class="section-heading"><h2>Visitas registradas</h2><p>Conteos acumulados de las experiencias públicas.</p></div>
<div class="stats-grid stats-grid-three">
    <x-admin.stat label="Total de visitas" :value="$counts['visits']" icon="link" />
    <x-admin.stat label="Visitas NFC" :value="$counts['nfc']" icon="link" />
    <x-admin.stat label="Visitas QR" :value="$counts['qr']" icon="link" />
</div>
<div class="section-heading"><h2>Agenda</h2><p>Citas de hoy en Ciudad de México y estado general de las reservas.</p></div>
<div class="stats-grid">
    <x-admin.stat label="Citas de hoy" :value="$counts['appointments_today']" icon="calendar" />
    <x-admin.stat label="Pendientes" :value="$counts['appointments_pending']" icon="calendar" />
    <x-admin.stat label="Confirmadas" :value="$counts['appointments_confirmed']" icon="calendar" />
    <x-admin.stat label="Próximas" :value="$counts['appointments_upcoming']" icon="calendar" />
</div>
<p><a class="btn btn-secondary" href="{{ route('admin.appointments.index') }}">Abrir agenda</a></p>
@endif
@endsection
