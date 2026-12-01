@extends('layouts.admin')
@section('title','Planes')
@section('subtitle','Administra planes y precios')
@push('public-link-styles')<link rel="stylesheet" href="{{ asset('assets/admin/plan-selection.css') }}?v={{ filemtime(public_path('assets/admin/plan-selection.css')) }}">@endpush
@section('content')
<link rel="stylesheet" href="{{ asset('assets/admin/plans.css') }}?v={{ filemtime(public_path('assets/admin/plans.css')) }}">
<link rel="stylesheet" href="{{ asset('assets/admin/commercial.css') }}?v={{ filemtime(public_path('assets/admin/commercial.css')) }}">
@include('admin.agenda.errors')
<details class="plans-create" @if(old('_form') === hash('sha256', route('admin.plans.store').'|resources/views/admin/saas/plans.blade.php:0')) open @endif>
<summary class="btn">+ Nuevo plan</summary>
<div class="plans-create-panel"><h2>Nuevo plan</h2>@include('admin.saas.plan-form', ['plan' => new \App\Models\Plan])</div>
</details>
<p class="muted">Los cambios de precio se aplican a futuras suscripciones. Los contratos vigentes conservan sus valores.</p>
<section class="plans-catalogue" aria-label="Catálogo de planes">
<div class="plans-toolbar"><label>Buscar planes<input type="search" id="plans-search" placeholder="Nombre, servicio o capacidad…"></label><label>Estado<select id="plans-state"><option value="">Todos los estados</option><option value="active">Activos</option><option value="inactive">Inactivos</option></select></label><span class="plans-order">Fijados primero · Nombre</span></div>
<p id="plans-empty" hidden role="status">No hay planes que coincidan con la búsqueda.</p>
@foreach($plans as $plan)
@php
    $components = $plan->solutions->filter(fn ($row) => $row->commercialSolution);
    $service = $components->count() > 1 ? 'package' : ($components->first()?->commercialSolution?->slug ?? 'other');
    [$initial, $tone] = match ($service) {
        'loyalty' => ['F', 'violet'], 'appointments' => ['A', 'blue'],
        'product-sheets' => ['FP', 'green'], 'smart-links' => ['SL', 'cyan'],
        'package' => ['P', 'amber'], default => [mb_strtoupper(mb_substr($components->first()?->commercialSolution?->name ?? $plan->name, 0, 1)), 'slate'],
    };
@endphp
<article class="card plan-card {{ $plan->is_featured ? 'is-featured' : '' }}" data-plan-search="{{ app(\App\Services\CommercialPlanPresentation::class)->label($plan) }}" data-plan-state="{{ $plan->is_active ? 'active' : 'inactive' }}" aria-labelledby="plan-title-{{ $plan->id }}">
@can('internal')
@if($plan->slug !== \App\Services\FreeTrial::PLAN)
<form class="plan-feature-action" method="POST" action="{{ route('admin.plans.featured', $plan) }}">
    @csrf @method('PATCH')
    <input type="hidden" name="is_featured" value="{{ $plan->is_featured ? 0 : 1 }}">
    @if($plan->is_featured)<span class="plan-feature-label">📌 Fijado</span>@endif
    <button class="btn primary" type="submit">{{ $plan->is_featured ? 'Desfijar' : 'Fijar' }}<span class="sr-only"> {{ $plan->name }}</span></button>
</form>
@endif
@endcan
@php
    $planForms = [hash('sha256', route('admin.plans.update', $plan).'|resources/views/admin/saas/plans.blade.php:0'), 'plan-solutions-'.$plan->id];
@endphp
<details class="plan-details" name="plan-editor" @if(in_array(old('_form'), $planForms, true)) open @endif>
<summary>
    <span class="plan-initial tone-{{ $tone }}" aria-hidden="true">{{ $initial }}</span>
    <span class="plan-identity"><strong id="plan-title-{{ $plan->id }}">{{ $plan->name }}</strong><span class="plan-description">{{ $plan->description }}</span><span class="plan-service-tags">@forelse($components as $component)<span>{{ $component->commercialSolution->name }}</span>@empty<span>Sin servicios configurados</span>@endforelse</span></span>
    <span class="plan-capacities">@foreach($components as $component)@php($limits = (array) $component->limits)@foreach(\App\Services\CommercialSolutionMetrics::forSolution($component->commercialSolution->slug) as $key => $definition)<span><span aria-hidden="true">✓</span> {{ $definition['label'] }}: <strong>{{ !array_key_exists($key, $limits) ? 'Sin definir' : ($limits[$key] === null ? 'Sin límite contractual' : number_format($limits[$key])) }}</strong></span>@endforeach @endforeach</span>
    <span class="plan-commercial"><span class="plan-summary-price">${{ number_format((float) $plan->price, 2) }} {{ $plan->currency }}</span><span class="muted">{{ \App\Models\Plan::INTERVALS[$plan->billing_interval] ?? $plan->billing_interval }}</span><span class="plan-status {{ $plan->is_active ? 'active' : '' }}">{{ $plan->is_active ? 'Activo' : 'Inactivo' }}</span><span class="plan-summary-action">Editar plan <span aria-hidden="true">→</span></span></span>
</summary>
<div class="plan-editor"><h3>Datos del plan</h3>
@include('admin.saas.plan-form')
<section class="plan-integration" aria-label="Soluciones incluidas en {{ $plan->name }}">
<h3>Soluciones incluidas</h3>
@if($plan->solutions->isEmpty())<p class="muted">Completa las soluciones antes de contratar este plan.</p>@endif
<p class="muted">Estos cambios aplicarán a nuevas contrataciones. Los contratos existentes conservarán sus condiciones.</p>
<form method="POST" action="{{ route('admin.plans.solutions', $plan) }}">
    @formStart('plan-solutions-'.$plan->id)
    @csrf @method('PUT')
    @include('admin.commercial.selection', ['selected' => $plan->solutions])
    <button type="submit">Guardar soluciones del plan</button>
</form>
</section>
</div></details>
</article>
@endforeach
</section>
<script src="{{ asset('assets/admin/plans.js') }}?v={{ filemtime(public_path('assets/admin/plans.js')) }}" defer></script>
@endsection
