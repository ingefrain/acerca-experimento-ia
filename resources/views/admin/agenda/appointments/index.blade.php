@extends('layouts.admin')
@section('title', 'Agenda')
@section('subtitle', 'Horarios de Ciudad de México')
@section('content')
@include('admin.agenda.navigation')
<div class="page-intro"><div><h2>Agenda de citas</h2><p>{{ $appointments->total() }} resultados</p></div></div>
@include('admin.agenda.errors')
@include('admin.agenda.appointments.filters')
@if($appointments->isEmpty())<x-admin.empty-state title="No hay citas" description="Las reservas aparecerán aquí. Revisa los filtros o configura servicios y horarios." />@else
<div class="card table-wrap desktop-table"><table><thead><tr><th>Fecha / hora</th><th>Cliente</th><th>Servicio / profesional</th><th>Organización / sucursal</th><th>Estado / origen</th><th>Acción</th></tr></thead><tbody>
@foreach($appointments as $appointment)<tr><td>{{ $appointment->starts_at->setTimezone(config('acerca.timezone'))->format('d/m/Y H:i') }}</td><td class="table-primary">{{ $appointment->customer_name }}</td><td>{{ $appointment->service->name }}<span class="table-secondary">{{ $appointment->staffMember->name }}</span></td><td>{{ $appointment->organization->name }}<span class="table-secondary">{{ $appointment->branch?->name ?? 'General' }}</span></td><td><x-admin.appointment-status :status="$appointment->status" /><span class="table-secondary">{{ $appointment->source }}</span></td><td><a class="btn btn-secondary" href="{{ route('admin.appointments.show', $appointment) }}">Ver</a></td></tr>@endforeach
</tbody></table></div>
<div class="mobile-cards">@foreach($appointments as $appointment)@include('admin.agenda.appointments.card')@endforeach</div>
<div class="pagination">{{ $appointments->onEachSide(1)->links('admin.partials.pagination', ['noun' => 'citas']) }}</div>
@endif
@endsection
