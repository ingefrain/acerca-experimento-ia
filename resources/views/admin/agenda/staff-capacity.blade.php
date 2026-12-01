@if($organization)
@php($capacity = app(\App\Services\AgendaStaffCapacity::class)->summary($organization))
<p class="muted" role="status">
@if($capacity['capacity'] === null)
<strong>Capacidad pendiente de regularización</strong> · {{ $capacity['used'] }} profesionales activos. Tu contrato no tiene una capacidad de Agenda definida. Conservamos los profesionales y reservas existentes; contacta a ACERCA para confirmar la capacidad antes de habilitar otro profesional.
@else
<strong>{{ $capacity['used'] }} de {{ $capacity['capacity'] }} profesionales</strong> · {{ $capacity['available'] }} {{ $capacity['available'] === 1 ? 'disponible' : 'disponibles' }}.
@if($capacity['available'] === 0) Desactiva un profesional o contacta a ACERCA para ampliar capacidad. @endif
@endif
</p>
@endif
