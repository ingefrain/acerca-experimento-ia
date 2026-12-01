@props(['setup', 'status', 'enabled' => true, 'name'])
@php
    $percent = $setup['percent'];
    $muted = !$enabled || in_array($status, ['cancelled', 'expired', 'suspended', 'missing']);
    $tone = $muted ? 'muted' : ($percent <= 30 ? 'low' : ($percent < 70 ? 'medium' : 'high'));
@endphp
@if($percent === 100)
<span class="clients-ready"><span aria-hidden="true">✓</span> Listo</span>
@else
<div class="clients-setup clients-setup-{{ $tone }}">
    <div class="clients-progress"><span>{{ $percent }}%</span>@unless($muted)<progress max="100" value="{{ $percent }}" aria-label="Configuración de {{ $name }}"></progress>@endunless</div>
    <span class="clients-subline">{{ $muted ? 'Configuración incompleta' : ($percent <= 30 ? 'Necesita apoyo' : ($percent < 70 ? 'En configuración' : 'Casi listo')) }}</span>
</div>
@endif
