@extends('layouts.admin')
@section('title', $record->name)
@section('subtitle', $kind === 'services' ? 'Agenda · Servicio' : 'Agenda · Profesional')
@section('content')
@include('admin.agenda.errors')
<div class="page-intro"><div><h2>{{ $record->name }}</h2><p>{{ $record->organization->name }} · {{ $record->branch?->name ?? 'General de la organización' }}</p></div>@include('admin.agenda.resources.actions')</div>
<div class="card"><dl><dt>Estado</dt><dd><x-admin.badge :status="$record->is_active ? 'active' : 'inactive'" /></dd>
@if($kind === 'services')
<dt>Duración</dt><dd>{{ $record->duration_minutes }} minutos</dd><dt>Precio MXN</dt><dd>{{ $record->price !== null ? '$'.number_format((float) $record->price, 2) : 'No definido' }}</dd><dt>Descripción</dt><dd>{{ $record->description ?: '—' }}</dd><dt>Profesionales</dt><dd>{{ $record->staffMembers->pluck('name')->join(', ') ?: 'Sin asignaciones' }}</dd>
@else
<dt>Email</dt><dd>{{ $record->email ?: '—' }}</dd><dt>Teléfono</dt><dd>{{ $record->phone ?: '—' }}</dd><dt>Biografía</dt><dd>{{ $record->bio ?: '—' }}</dd><dt>Servicios</dt><dd>{{ $record->services->pluck('name')->join(', ') ?: 'Sin asignaciones' }}</dd>
@endif
<dt>Reserva pública</dt><dd><a class="url" href="{{ route('booking.show', $record->organization->slug) }}" target="_blank" rel="noopener noreferrer">{{ route('booking.show', $record->organization->slug) }}</a></dd></dl><x-admin.public-link-actions :url="route('booking.show', $record->organization->slug)" :qr-url="route('admin.appointments.public-qr', ['organization_id' => $record->organization_id])" :name="'Agenda · '.$record->organization->name" /></div>
<p><a class="btn btn-secondary" href="{{ route('admin.appointments.setup', ['organization_id' => $record->organization_id]) }}">Continuar configuración de Agenda</a></p>
@if($kind === 'staff') @include('admin.agenda.staff-schedule', ['staff' => $record]) @endif
@endsection
