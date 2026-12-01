@extends('layouts.admin')
@section('title', 'Capacidad de Fidelización')
@section('subtitle', 'Tu plan y tus servicios permanecen intactos')
@section('styles')<link rel="stylesheet" href="{{ asset('assets/admin/loyalty.css') }}">@endsection
@section('content')
<div class="loyalty-customer-page">
<div class="page-intro"><h2>Mejorar plan</h2>@include('admin.loyalty.navigation')</div>
@foreach($errors->all() as $message)<x-admin.alert variant="error">{{ $message }}</x-admin.alert>@endforeach
@include('admin.loyalty.capacity-summary')
@if($capacity['subscription']?->is_free_trial)
<section class="card"><p>Tu prueba incluye {{ $capacity['tier'] === 'unlimited' ? 'Fidelización sin límite contractual' : number_format($capacity['capacity'] ?? 0).' consumidores activos' }} hasta su vencimiento original. La oferta en evaluación y la contratación posterior se gestionan por separado desde <a href="{{ route('admin.subscription') }}">Mi plan</a>.</p></section>
@elseif(!$capacity['included'])
<section class="card"><h2>Asignación inicial explícita</h2><p>El contrato existente no define la capacidad incluida. No se interpretará como ilimitado. ACERCA debe confirmar esa condición antes de habilitar nuevas altas o cambios de nivel. Los consumidores existentes pueden seguir operando.</p>
@can('internal')
<form method="POST" action="{{ route('admin.loyalty.capacity.initialize', ['organization_id' => $organization->id]) }}">
@formStart('loyalty-initialize') @csrf
<label for="included-tier">Capacidad incluida acordada</label><select id="included-tier" name="tier" required>@foreach(app(\App\Services\LoyaltyCommercial::class)->levels() as $key => $tier)<option value="{{ $key }}">{{ $tier['name'] }} · {{ $tier['capacity'] ?? 'Sin límite' }}</option>@endforeach</select>
<label class="check"><input type="checkbox" name="confirmed" value="1" required> Confirmo que esta es la capacidad incluida acordada. El precio base no cambia.</label>
<button type="submit">Asignar capacidad incluida</button></form>
@endcan</section>
@else
<section class="card"><p>La capacidad cambia inmediatamente. La diferencia se paga a partir de la siguiente orden mensual que se genere. No se cobran diferencias ahora, no se prorratea y las órdenes existentes conservan su importe.</p>
<p>Precio base: <strong>{{ \App\Services\Money::format(\App\Services\Money::cents($capacity['subscription']->amount)) }}</strong>. Nivel incluido: <strong>{{ app(\App\Services\LoyaltyCommercial::class)->levels()[$capacity['included']]['name'] }}</strong>.</p>
<p>Aplicación del nuevo importe: <strong>siguiente orden mensual nueva</strong>@if($capacity['subscription']->renews_at) · Renovación habitual: {{ $capacity['subscription']->renews_at->setTimezone(config('acerca.timezone'))->format('d/m/Y') }}@endif. Si esa orden ya existe, conservará su importe.</p>
@if($capacity['solution']->loyalty_changed_period_start)<p class="muted">Último cambio registrado para el periodo que inició el {{ $capacity['solution']->loyalty_changed_period_start->setTimezone(config('acerca.timezone'))->format('d/m/Y') }}. Máximo un cambio por periodo.</p>@endif
</section>
<div class="loyalty-tier-options">
@foreach(app(\App\Services\LoyaltyCommercial::class)->levels() as $key => $tier)
@php
    $supplement = app(\App\Services\LoyaltyCommercial::class)->surchargeCents($capacity['subscription'], $key);
    $monthly = app(\App\Services\LoyaltyCommercial::class)->monthlyCents($capacity['subscription'], $key);
    $difference = $monthly - $capacity['monthly_cents'];
@endphp
<section class="card"><h2>{{ $tier['name'] }}{{ $capacity['tier'] === $key ? ' · Actual' : '' }}</h2><p><strong>{{ $tier['capacity'] ?? 'Sin límite contractual' }}</strong> consumidores activos.</p><p>Precio individual: {{ \App\Services\Money::format($tier['cents']) }} / mes.</p><p>Diferencia sobre el nivel incluido: <strong>{{ \App\Services\Money::format($supplement) }}</strong> / mes.</p><p>Nuevo importe mensual total: <strong>{{ \App\Services\Money::format($monthly) }}</strong>.</p>
@if($capacity['tier'] !== $key)
<p>Cambio respecto al importe actual: <strong>{{ $difference < 0 ? '−' : '+' }}{{ \App\Services\Money::format(abs($difference)) }}</strong> / mes.</p>
<form method="POST" action="{{ route('admin.loyalty.capacity.change', ['organization_id' => $organization->id]) }}">@formStart('loyalty-tier-'.$key) @csrf<input type="hidden" name="tier" value="{{ $key }}">
<label class="check"><input type="checkbox" name="confirmed" value="1" required> Confirmo este cambio inmediato de capacidad y el importe de los próximos cargos.</label><button type="submit">Elegir {{ $tier['name'] }}</button></form>
@endif</section>
@endforeach</div>
@endif
</div>
@endsection
