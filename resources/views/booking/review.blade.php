@extends('booking.layout')
@section('booking-content')
<p class="booking-progress">Paso 5 de 5</p><h1>Revisa tu reserva</h1>
@include('booking.steps', ['currentStep' => 5])
<p class="booking-muted">El horario se reservará al confirmar.</p>
<div class="booking-card"><dl><dt>Servicio</dt><dd>{{ $service->name }}</dd><dt>Profesional</dt><dd>{{ $staff->name }}</dd>@if($branch)<dt>Sucursal</dt><dd>{{ $branch->name }}</dd>@endif<dt>Fecha</dt><dd>{{ $start->format('d/m/Y') }}</dd><dt>Horario</dt><dd>{{ $start->format('H:i') }}–{{ $start->addMinutes($service->duration_minutes)->format('H:i') }}</dd><dt>Duración</dt><dd>{{ $service->duration_minutes }} minutos</dd><dt>Nombre</dt><dd>{{ $data['customer_name'] }}</dd><dt>Teléfono</dt><dd>{{ $data['customer_phone'] }}</dd>@if(!empty($data['customer_email']))<dt>Email</dt><dd>{{ $data['customer_email'] }}</dd>@endif</dl>
<form method="POST" action="{{ route('booking.store', $organization->slug) }}">
@formStart('booking-'.$organization->id)
@csrf @foreach($data as $field => $value)<input type="hidden" name="{{ $field }}" value="{{ $value }}">@endforeach<button type="submit">Confirmar reserva</button><x-privacy-notice :organization="$organization ?? null" />
</form>
<a class="booking-button booking-secondary" href="{{ route('booking.show', ['organizationSlug' => $organization->slug] + \Illuminate\Support\Arr::only($data, ['branch_id', 'service_id', 'staff_member_id', 'date', 'time'])) }}">Volver a datos</a></div>
@endsection
