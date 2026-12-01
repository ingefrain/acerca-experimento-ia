@props(['progress', 'billing' => false])
@if($billing)
<div class="setup-progress">
    <span class="setup-progress-icon" aria-hidden="true"><x-admin.icon name="target" /></span>
    <div class="setup-progress-copy">
        <div class="setup-progress-heading">
            <p class="setup-eyebrow"><strong>Configuración del cliente</strong> · {{ collect($progress['steps'])->where('done', true)->count() }} de {{ count($progress['steps']) }} pasos completos</p>
            <strong>{{ $progress['percent'] }}% configurado</strong>
        </div>
        <progress value="{{ $progress['percent'] }}" max="100" aria-label="Avance de configuración del cliente">{{ $progress['percent'] }}%</progress>
    </div>
</div>
@else
<div class="setup-progress"><p class="setup-eyebrow">Configuración del cliente · {{ collect($progress['steps'])->where('done', true)->count() }} de {{ count($progress['steps']) }} pasos completos</p><div><strong>{{ $progress['percent'] }}% configurado</strong><span>{{ $progress['completed'] ? ($progress['ready'] ? 'Listo' : 'Revisar configuración') : 'En configuración' }}</span></div><progress value="{{ $progress['percent'] }}" max="100" aria-label="Avance de configuración del cliente">{{ $progress['percent'] }}%</progress></div>
@endif

@php
    $pendingSetup = collect($progress['steps'])->flatMap(fn ($step) => $step['items'] ?? [])->where('done', false)->unique('label');
@endphp
@if($pendingSetup->isNotEmpty())
<section class="card" aria-label="Requisitos pendientes de configuración">
    <h2>Qué falta para completar la configuración</h2>
    <ul>@foreach($pendingSetup as $item)<li>{{ $item['label'] }}</li>@endforeach</ul>
</section>
@endif
