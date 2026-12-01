@extends('layouts.admin')
@section('title', 'Liberar capacidad')
@section('subtitle', 'Desactiva consumidores sin perder su historial')
@section('styles')<link rel="stylesheet" href="{{ asset('assets/admin/loyalty.css') }}">@endsection
@section('content')
<div class="loyalty-customer-page">
<div class="page-intro"><h2>Limpieza de consumidores</h2>@include('admin.loyalty.navigation')</div>
@foreach($errors->all() as $message)<x-admin.alert variant="error">{{ $message }}</x-admin.alert>@endforeach
<section class="card"><p>La desactivación libera capacidad y conserva clientes, visitas, ciclos y recompensas. Pausa el registro de visitas y el canje hasta reactivar. Esta herramienta no elimina datos personales ni sustituye una solicitud formal de privacidad.</p>
<form method="GET" action="{{ route('admin.loyalty.cleanup') }}"><input type="hidden" name="organization_id" value="{{ $organization->id }}"><label for="activity">Actividad</label><div class="loyalty-input-action"><select id="activity" name="activity">@foreach(['none' => 'Sin visitas', '90' => 'Sin actividad durante 90 días', '180' => 'Sin actividad durante 180 días', '365' => 'Sin actividad durante 365 días'] as $value => $label)<option value="{{ $value }}" @selected((string)$value === $filter)>{{ $label }}</option>@endforeach</select><button type="submit" aria-label="Filtrar consumidores"><x-admin.icon name="search" size="20" /></button></div></form></section>
<form class="card" method="POST" action="{{ route('admin.loyalty.customers.state', ['organization_id' => $organization->id]) }}">
@formStart('loyalty-cleanup') @csrf<input type="hidden" name="is_active" value="0">
<p class="muted">Ordenados por última actividad, del más antiguo al más reciente. Selecciona uno o varios consumidores.</p>
@forelse($customers as $customer)
<article class="loyalty-cleanup-row"><label class="check"><input type="checkbox" name="customer_ids[]" value="{{ $customer->id }}"> <span><strong>{{ $customer->name }}</strong><br>{{ $customer->phone_normalized }}<br><small>{{ $customer->last_visit_at ? 'Última visita: '.\Carbon\CarbonImmutable::parse($customer->last_visit_at)->setTimezone(config('acerca.timezone'))->format('d/m/Y') : 'Sin visitas · Alta: '.$customer->created_at->format('d/m/Y') }}</small></span></label>
@if($customer->pending_rewards_count)<x-admin.alert variant="info">{{ $customer->pending_rewards_count }} recompensa(s) pendiente(s). Se conservarán; su canje quedará pausado.</x-admin.alert>@endif</article>
@empty<p>No hay consumidores que coincidan con este filtro.</p>@endforelse
@if($customers->count())<label class="check"><input type="checkbox" name="confirmed" value="1" required> Confirmo desactivar únicamente los consumidores seleccionados, conservando su historial y recompensas.</label><button type="submit">Desactivar seleccionados</button>@endif
</form>{{ $customers->links('admin.partials.pagination') }}
</div>
@endsection
