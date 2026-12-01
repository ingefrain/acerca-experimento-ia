@extends('layouts.admin')
@section('title', 'Fidelización')
@section('subtitle', 'Busca y selecciona a tus clientes')
@section('styles')<link rel="stylesheet" href="{{ asset('assets/admin/loyalty.css') }}">@endsection
@section('content')
@if(!$organization)
    <div class="card">
        <h2>Selecciona un negocio</h2>
        <p class="muted">Los consumidores se consultan dentro de una sola organización.</p>
        <form method="GET" action="{{ route('admin.loyalty.index') }}">
            <label for="organization_id">Organización</label>
            <div class="loyalty-input-action"><select id="organization_id" name="organization_id" required>
                <option value="">Selecciona</option>
                @foreach($organizations as $item)<option value="{{ $item->id }}">{{ $item->name }}</option>@endforeach
            </select><button type="submit" aria-label="Seleccionar negocio" title="Seleccionar negocio"><x-admin.icon name="chevron" size="20" /></button></div>
        </form>
    </div>
@else
    <div class="page-intro"><div><h2>Clientes de {{ $organization->name }}</h2><p>Escribe el teléfono para abrir su tarjeta o registrar un cliente nuevo.</p></div>@include('admin.loyalty.navigation')</div>
    @can('create', \App\Models\LoyaltyVisit::class)
    @include('admin.loyalty.portal-qr-modal')
    @endcan
    @include('admin.loyalty.capacity-summary')
    @foreach($errors->get('capacity') as $message)<x-admin.alert variant="error">{{ $message }}</x-admin.alert>@endforeach
    @if(!$program)
    <x-admin.alert variant="info">
        El programa aún no está configurado.
        @can('update', $organization)<a href="{{ route('admin.loyalty.configuration', ['organization_id' => $organization->id]) }}">Completar configuración</a>@else Solicita al administrador que complete la configuración.@endcan
    </x-admin.alert>
    @endif
    <form id="loyalty-customer-search" data-suggestions-url="{{ route('admin.loyalty.customers.suggestions', ['organization_id' => $organization->id]) }}" class="card loyalty-search" method="GET" action="{{ route('admin.loyalty.index') }}">
        <input type="hidden" name="organization_id" value="{{ $organization->id }}">
        <div><label for="q">Teléfono del cliente</label><div class="loyalty-input-action"><input id="q" type="tel" inputmode="tel" autocomplete="off" aria-controls="loyalty-suggestions" aria-expanded="false" name="q" maxlength="40" enterkeyhint="search" value="{{ $search }}" placeholder="3312345678 o +52"><button type="submit" aria-label="Buscar clientes" title="Buscar clientes"><x-admin.icon name="search" size="20" /></button></div></div>
        @if($search !== '')<a class="btn btn-secondary loyalty-clear-search" href="{{ route('admin.loyalty.index', ['organization_id' => $organization->id]) }}">Limpiar</a>@endif
    </form>
    <div id="loyalty-suggestions" class="loyalty-suggestions" hidden aria-label="Clientes encontrados"></div>
    <p id="loyalty-search-status" class="sr-only" aria-live="polite"></p>
    @php
        $phoneSearch = \App\Models\LoyaltyCustomer::normalizePhone($search);
        $showRegistration = old('phone') !== null || $errors->has('name') || $errors->has('phone') || $canRegisterPhone;
    @endphp
    @can('create', \App\Models\LoyaltyCustomer::class)
    <details class="card loyalty-registration" id="loyalty-registration" @if(!$showRegistration) hidden @endif @if(old('phone') !== null || $errors->has('name') || $errors->has('phone')) open @endif>
        <summary>+ Registrar nuevo cliente</summary>
        <form method="POST" action="{{ route('admin.loyalty.customers.store', ['organization_id' => $organization->id]) }}">
            @formStart('loyalty-customer') @csrf
            <input type="hidden" name="organization_id" value="{{ $organization->id }}">
            @if(!$capacity['tier'] || ($capacity['capacity'] !== null && $capacity['available'] === 0))<x-admin.alert variant="info">{{ !$capacity['tier'] ? 'Define la capacidad incluida antes de dar de alta consumidores activos.' : 'Capacidad completa. Puedes operar clientes existentes y liberar lugares desde Configuración.' }}</x-admin.alert>@endif
            <label for="customer_name">Nombre *</label>
            <input id="customer_name" name="name" maxlength="255" required autocomplete="name" value="{{ $formState->old('name') }}" @fieldAttributes('name', true)>@fieldError('name')
            <label for="customer_phone">Verifica el teléfono *</label>
            <input id="customer_phone" name="phone" type="tel" inputmode="tel" maxlength="40" autocomplete="tel" required value="{{ $formState->old('phone', $search) }}" @fieldAttributes('phone', true)>@fieldError('phone')
            <small>10 dígitos mexicanos; también puedes usar +52.</small>
            <div class="actions form-actions"><button type="submit">Registrar y abrir tarjeta</button></div>
        </form>
    </details>
    @endcan
    <div class="loyalty-operation loyalty-operation-list">
        <section class="card loyalty-list">
            <h2>Clientes registrados</h2>
            @forelse($customers as $customer)
            <a class="loyalty-customer-row" href="{{ route('admin.loyalty.customers.show', [$customer, 'organization_id' => $organization->id]) }}" aria-label="Abrir tarjeta de {{ $customer->name }}">
                <div><strong>{{ $customer->name }}</strong><span class="table-secondary">{{ $customer->phone_normalized }} · {{ $customer->is_active ? 'Activo' : 'Inactivo' }}</span>
                @if($customer->has_pending_rewards)<small class="loyalty-commercial-warning">Tiene recompensas pendientes.</small>@endif
                </div><x-admin.icon name="chevron" size="20" />
            </a>
            @empty
                <p class="muted">{{ $search !== '' ? 'No encontramos clientes con esos datos en este negocio.' : 'Aún no hay clientes. Registra al primero para comenzar.' }}</p>
            @endforelse
            <div class="pagination">{{ $customers->links('admin.partials.pagination') }}</div>
        </section>

    </div>
@endif
@endsection

@push('scripts')<script src="{{ asset('assets/admin/loyalty.js') }}" defer></script>@endpush

@push('scripts')
<script src="{{ asset('assets/loyalty-qr.js') }}?v={{ filemtime(public_path('assets/loyalty-qr.js')) }}" defer></script>
<script src="{{ asset('assets/admin/loyalty-portal-qr.js') }}?v={{ filemtime(public_path('assets/admin/loyalty-portal-qr.js')) }}" defer></script>
<script src="{{ asset('assets/admin/loyalty-inbox.js') }}?v={{ filemtime(public_path('assets/admin/loyalty-inbox.js')) }}" defer></script>
@endpush
