@extends('booking.layout')
@section('booking-content')
<p class="booking-progress">Reserva registrada</p>
@if($appointment->requires_customer_confirmation && !$appointment->customer_confirmed_at && in_array($appointment->status, \App\Models\Appointment::BLOCKING_STATUSES, true) && $appointment->starts_at->isFuture())
<h1>Tu cita está casi lista</h1><p>Revisa tu correo para confirmar tu cita.</p>
<p>El enlace de confirmación se enviará a <strong>{{ mb_substr($appointment->customer_email, 0, 1).'***@'.\Illuminate\Support\Str::after($appointment->customer_email, '@') }}</strong>.</p>
<p>Abre el enlace antes de la hora de tu cita para verificar tu reserva. Si no llega, revisa spam o comunícate con el negocio.</p>
@elseif($appointment->customer_confirmed_at)
<h1>Correo confirmado</h1><p>Tu reserva quedó verificada correctamente.</p>
@else
<h1>Tu cita está registrada</h1>
@if($appointment->customer_email && app(\App\Services\NotificationDispatcher::class)->canDeliverEmail())<p>Recibirás los detalles por correo. Si no llegan, comunícate con el negocio.</p>@endif
@endif
@include('booking.appointment-summary')
<a href="{{ route('booking.show', $organization->slug) }}" class="booking-button booking-secondary">Volver al negocio</a>
@endsection
