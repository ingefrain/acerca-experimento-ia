<div class="booking-card"><dl>
<dt>Negocio</dt><dd>{{ $organization->name }}</dd>
<dt>Servicio</dt><dd>{{ $appointment->service->name }}</dd>
<dt>Profesional</dt><dd>{{ $appointment->staffMember->name }}</dd>
@if($appointment->branch)<dt>Sucursal</dt><dd>{{ $appointment->branch->name }}</dd>@endif
<dt>Fecha</dt><dd>{{ $appointment->starts_at->setTimezone(config('acerca.timezone'))->format('d/m/Y') }}</dd>
<dt>Horario</dt><dd>{{ $appointment->starts_at->setTimezone(config('acerca.timezone'))->format('H:i') }}–{{ $appointment->ends_at->setTimezone(config('acerca.timezone'))->format('H:i') }}</dd>
<dt>Estado de la cita</dt><dd>{{ \App\Models\Appointment::STATUSES[$appointment->status] }}</dd>
@if($appointment->requires_customer_confirmation)<dt>Verificación del cliente</dt><dd>{{ $appointment->customer_confirmed_at ? 'Correo confirmado' : 'Sin verificar' }}</dd>@endif
</dl>
@if($appointment->status === 'pending')<p class="booking-muted">El negocio revisará tu solicitud. La reserva queda pendiente de confirmación del negocio.</p>@endif
<p class="booking-muted">Para cambios, comunícate directamente con el negocio.</p></div>
