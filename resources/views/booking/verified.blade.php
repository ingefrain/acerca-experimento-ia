@extends('booking.layout')
@section('booking-content')
@if($result === 'invalid')
<h1>Enlace no válido</h1><p>No pudimos verificar la reserva. Usa el enlace completo de tu correo o comunícate con el negocio.</p>
@elseif($result === 'expired')
<h1>Enlace vencido</h1><p>Esta reserva ya no admite verificación por correo. Comunícate con el negocio.</p>
@else
<p class="booking-progress">✓ Correo confirmado</p>
<h1>{{ $result === 'already' ? 'Tu reserva ya fue verificada' : 'Tu reserva quedó verificada correctamente' }}</h1>
<p>{{ $result === 'already' ? 'Tu correo ya fue confirmado. No necesitas repetir este paso.' : 'Confirmaste tu reserva por correo. La aceptación del negocio se gestiona por separado.' }}</p>
@include('booking.appointment-summary')
@endif
<a href="{{ route('booking.show', $organization->slug) }}" class="booking-button booking-secondary">Volver al negocio</a>
@endsection
