@extends('layouts.admin')
@section('title', 'Vinculaciones')
@section('subtitle', 'Confirma presencialmente el acceso de tus clientes')
@section('body-class', 'loyalty-requests-page loyalty-self-service')
@section('styles')
<link rel="stylesheet" href="{{ asset('assets/admin/loyalty.css') }}"><link rel="stylesheet" href="{{ asset('assets/admin/loyalty-requests.css') }}"><link rel="stylesheet" href="{{ asset('assets/loyalty-binding.css') }}?v={{ filemtime(public_path('assets/loyalty-binding.css')) }}">
@endsection
@section('content')
@if(!$organization)
<section class="card"><h2>Selecciona un negocio</h2><form method="GET"><label for="org">Organización</label><select id="org" name="organization_id" required>@foreach($organizations as $org)<option value="{{ $org->id }}">{{ $org->name }}</option>@endforeach</select><button>Ver vinculaciones</button></form></section>
@else
<div data-loyalty-inbox>
@include('admin.loyalty.inbox-notice')
<div class="page-intro requests-heading"><div><h2>{{ $organization->name }}</h2><p>Autorizar acceso no registra visitas.</p></div>@include('admin.loyalty.navigation')</div>
@if($errors->any())<x-admin.alert variant="error">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</x-admin.alert>@endif
<div class="requests-toolbar"><h2>Vinculaciones pendientes (<span data-inbox-count>{{ $pending->total() }}</span>)</h2><a class="btn btn-secondary" data-inbox-refresh href="{{ request()->fullUrl() }}">Actualizar</a></div>
<p data-inbox-status role="status" aria-live="polite">Actualización automática cada 15 segundos.</p>
<p data-network-message role="status" hidden>Sin conexión. Consulta el estado con Actualizar antes de volver a intentar.</p>
<div data-inbox-list>@include('admin.loyalty.bindings-list')</div>
</div>
@endif
@endsection



@push('scripts')<script src="{{ asset('assets/admin/loyalty-inbox.js') }}?v={{ filemtime(public_path('assets/admin/loyalty-inbox.js')) }}" defer></script>@endpush
