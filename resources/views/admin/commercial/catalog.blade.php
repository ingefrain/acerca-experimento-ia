@extends('layouts.admin')
@section('title', 'Soluciones')
@section('subtitle', 'Catálogo comercial')
@section('content')
<link rel="stylesheet" href="{{ asset('assets/admin/commercial.css') }}">
@include('admin.agenda.errors')
<div class="commercial-toolbar">
<p>Define las soluciones y sus niveles comerciales. Cada plan establece sus servicios incluidos, capacidades y precio total.</p>
<details class="card commercial-create" @if(old('_form') === 'solution-new') open @endif>
    <summary class="btn">+ Nueva solución</summary>
    @include('admin.commercial.solution-form', ['solution' => new \App\Models\CommercialSolution])
</details>
</div>
@php($explanations = ['adquisicion' => 'Ayuda a que te encuentren.', 'conversion' => 'Ayuda a que el cliente realice una acción.', 'retencion' => 'Ayuda a que regrese.', 'automatizacion' => 'Reduce trabajo manual.'])
@foreach(\App\Models\CommercialSolution::LAYERS as $layer => $label)
@php($group = $solutions->where('commercial_layer', $layer))
@if($group->isNotEmpty() || in_array($layer, ['adquisicion', 'conversion']))
<section aria-label="{{ $label }}" class="commercial-layer">
    <h2>{{ $label }}</h2><p class="muted">{{ $explanations[$layer] }}</p>
    @forelse($group as $solution)
    <article class="card commercial-catalog-item">
        <div class="commercial-item-heading"><h3>{{ $solution->name }}</h3><span class="badge">{{ $solution->is_active ? 'Activa' : 'Inactiva' }}</span></div>
        <p>{{ $solution->description }}</p>
        @if($solution->levels->isNotEmpty())
        <details><summary>{{ $solution->slug === 'loyalty' ? 'Capacidades y precios de ampliación' : 'Niveles comerciales' }}</summary>
        @if($solution->slug === 'product-sheets')<p class="muted">Cuenta fichas publicadas. Puedes editar o retirar fichas existentes; publicar y reactivar requieren capacidad disponible. Leads está incluido sin cuota de contactos.</p>@endif
        @if($solution->slug === 'menu')<p class="muted">Visualizaciones por mes. La medición y los avisos todavía no están habilitados; el menú no se bloquea por este límite.</p>@endif
        @if($solution->slug === 'appointments')<p class="muted">Profesionales activos: 1 Esencial, 3 Negocio y 10 Superior. La creación y reactivación respetan la capacidad contratada.</p>@endif
        @if($solution->slug !== 'loyalty')<p class="muted">Los niveles no habilitan mejoras automáticas. El precio total de cada oferta individual se administra en su plan y no se sincroniza automáticamente.</p>@endif
        @if($solution->slug === 'loyalty')<p class="muted">Los precios editados aplican a nuevas contrataciones o nuevos cambios de nivel. Los acuerdos existentes conservan su suplemento.</p>
        @else<p class="muted">Editar este catálogo no modifica planes, contratos ni órdenes existentes.</p>@endif
        @foreach($solution->levels as $level)
        <form method="POST" action="{{ route('admin.commercial-solutions.levels.update', $level) }}">
            @csrf @method('PUT') @formStart('service-level-'.$level->id)
            <h4>{{ $level->name }} · {{ $level->capacity ?? 'Sin límite contractual' }} · {{ \App\Services\CommercialSolutionMetrics::forSolution($solution->slug)[$level->metric]['label'] }}</h4>
            <div class="grid"><label>Nombre<input name="name" value="{{ $formState->old('name', $level->name) }}" maxlength="100" required></label>
            <label>Precio mensual MXN<input type="number" name="monthly_price" min="0" max="9999999999.99" step="0.01" value="{{ $formState->old('monthly_price', $level->monthly_price) }}" required></label></div>
            <input type="hidden" name="is_active" value="0"><label><input type="checkbox" name="is_active" value="1" @checked($formState->old('is_active', $level->is_active))> Disponible para contratar</label>
            <button type="submit">Guardar nivel</button>
        </form>
        @endforeach
        </details>
        @endif
        <details @if(old('_form') === 'solution-'.$solution->id) open @endif>
            <summary>Editar solución</summary>
            @include('admin.commercial.solution-form')
        </details>
    </article>
    @empty<p class="muted">Todavía no hay soluciones en esta capa.</p>@endforelse
</section>
@endif
@endforeach
<details class="card"><summary>¿Qué son las capas comerciales?</summary>
@foreach(\App\Models\CommercialSolution::LAYERS as $layer => $label)<p><strong>{{ $label }}</strong> · {{ $explanations[$layer] }}</p>@endforeach
</details>
@endsection
