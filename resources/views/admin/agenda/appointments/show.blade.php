@extends('layouts.admin')
@section('title', 'Detalle de cita')
@section('content')
@include('admin.agenda.errors')
@if($appointment->cancellation_reason)
<div class="card"><strong>{{ $appointment->cancellation_reason }}</strong><p>{{ $appointment->cancelled_at?->setTimezone(config('acerca.timezone'))->format('d/m/Y H:i') }} · {{ $appointment->cancelledBy?->name ?? 'Usuario no disponible' }}</p><p>Correo: {{ ['pending' => 'Pendiente', 'queued' => 'En cola', 'sent' => 'Enviado', 'manual' => 'Requiere seguimiento manual', 'failed' => 'Falló el aviso; requiere seguimiento manual'][$appointment->cancellation_notice_status] ?? 'No disponible' }}</p></div>
@endif
<div class="page-intro"><div><h2>{{ $appointment->customer_name }}</h2><p>{{ $appointment->organization->name }}</p></div><a class="btn btn-secondary" href="{{ route('admin.appointments.index') }}">Volver a citas</a></div>
<div class="detail-grid"><div class="card"><h2>Datos de la reserva</h2><dl>
<dt>Cliente</dt><dd>{{ $appointment->customer_name }}</dd><dt>Teléfono</dt><dd>{{ $appointment->customer_phone }}</dd><dt>Email</dt><dd>{{ $appointment->customer_email ?: '—' }}</dd>
<dt>Verificación del cliente</dt><dd>{{ $appointment->customer_confirmed_at ? 'Correo confirmado el '.$appointment->customer_confirmed_at->setTimezone(config('acerca.timezone'))->format('d/m/Y H:i') : ($appointment->requires_customer_confirmation ? 'Pendiente de verificar por correo' : 'No requerida') }}</dd>
<dt>Servicio</dt><dd>{{ $appointment->service->name }}</dd><dt>Profesional</dt><dd>{{ $appointment->staffMember->name }}</dd><dt>Sucursal</dt><dd>{{ $appointment->branch?->name ?? 'General' }}</dd>
<dt>Inicio</dt><dd>{{ $appointment->starts_at->setTimezone(config('acerca.timezone'))->format('d/m/Y H:i') }}</dd><dt>Fin</dt><dd>{{ $appointment->ends_at->setTimezone(config('acerca.timezone'))->format('d/m/Y H:i') }}</dd><dt>Duración reservada</dt><dd>{{ $appointment->duration_minutes }} minutos</dd><dt>Zona horaria</dt><dd>Ciudad de México</dd><dt>Origen</dt><dd>{{ $appointment->source }}</dd><dt>Notas</dt><dd>{{ $appointment->notes ?: '—' }}</dd><dt>Creada</dt><dd>{{ $appointment->created_at->setTimezone(config('acerca.timezone'))->format('d/m/Y H:i') }}</dd><dt>Referencia</dt><dd>{{ $appointment->public_reference }}</dd>
</dl></div><div class="card"><h2>Estado</h2><x-admin.appointment-status :status="$appointment->status" />@can('operate')<form method="POST" action="{{ route('admin.appointments.status', $appointment) }}">
@formStart(hash('sha256', (route('admin.appointments.status', $appointment)).'|resources/views/admin/agenda/appointments/show.blade.php:0'))
<p class="form-required-note">* Campos obligatorios. Los demás son opcionales.</p>
@csrf @method('PATCH')<label for="status">Cambiar estado *</label><select id="status" name="status" required @fieldAttributes('status', true)>@foreach(\App\Models\Appointment::STATUSES as $value => $label)<option value="{{ $value }}"  @selected($formState->hasOld('status') ? (string) $formState->old('status') === (string) (($value)) : ($appointment->status === $value))>{{ $label }}</option>@endforeach</select>@fieldError('status')<p class="muted">Pendiente y confirmada ocupan horario. Cancelada lo libera. Completa o marca la inasistencia después de la hora de fin.</p><button type="submit">Actualizar estado</button></form>@endcan</div></div>
@endsection
