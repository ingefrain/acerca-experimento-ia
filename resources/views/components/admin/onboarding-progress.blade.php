@props(['progress', 'internal' => false])
<section class="card setup-card">
<div class="section-heading"><div><h2>{{ $internal ? 'Módulos configurados' : 'Configura tu negocio a tu ritmo' }}</h2><p>El avance considera los datos básicos y las soluciones seleccionadas para tu negocio.</p></div><strong>{{ $progress['percent'] }}% configurado</strong></div>
<progress value="{{ $progress['percent'] }}" max="100" aria-label="Progreso de configuración">{{ $progress['percent'] }}%</progress>
<div class="setup-list">
@foreach($progress['steps'] as $step)
@php($navigable = ! $internal && filled($step['route'] ?? null) && \Illuminate\Support\Facades\Route::has($step['route']) && ($step['authorized'] ?? true))
@if($navigable)
<a class="setup-step setup-step-link" href="{{ route($step['route']) }}">
@else
<div class="setup-step">
@endif
<span class="setup-mark {{ $step['done'] ? 'complete' : '' }}" aria-label="{{ $step['done'] ? 'Configurado' : 'Pendiente' }}">{{ $step['done'] ? '✓' : '○' }}</span><div class="setup-step-content"><strong>{{ $step['label'] }}</strong><p class="muted">{{ $step['hint'] }}</p></div>
@if($navigable)<span class="setup-step-arrow" aria-hidden="true">→</span></a>@else</div>@endif
@endforeach
</div>
</section>

