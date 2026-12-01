@props(['status' => 'active'])
@php
    $labels = ['active' => 'Activo', 'inactive' => 'Inactivo', 'soon' => 'Próximamente'];
@endphp
<span {{ $attributes->class(['badge', 'badge-'.$status]) }}><span class="badge-dot" aria-hidden="true"></span>{{ $slot->isEmpty() ? ($labels[$status] ?? $status) : $slot }}</span>
