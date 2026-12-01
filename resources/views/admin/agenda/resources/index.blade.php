@extends('layouts.admin')
@section('title', $kind === 'services' ? 'Servicios' : 'Profesionales')
@section('subtitle', 'Agenda · Configuración')
@section('content')
@if($kind === 'staff') @include('admin.agenda.staff-capacity') @endif
<div class="page-intro"><div><h2>{{ $kind === 'services' ? 'Servicios reservables' : 'Tu equipo' }}</h2><p>{{ $kind === 'services' ? 'Duración, precio y profesionales de cada servicio.' : 'Servicios, horarios semanales y bloqueos de cada profesional.' }}</p></div><div class="actions"><a class="btn btn-secondary" href="{{ route('admin.appointments.setup', $organization ? ['organization_id' => $organization->id] : []) }}">Asistente de Agenda</a><x-admin.button :href="route('admin.'.$kind.'.create', $organization ? ['organization_id' => $organization->id] : [])">Crear {{ $kind === 'services' ? 'servicio' : 'profesional' }}</x-admin.button></div></div>
@if($records->isEmpty())
    <x-admin.empty-state title="Aún no hay registros" description="Crea un servicio y un profesional para configurar tu agenda." />
@else
<div class="card table-wrap desktop-table"><table><thead><tr><th>Nombre</th><th>Organización / sucursal</th><th>{{ $kind === 'services' ? 'Duración / precio' : 'Servicios' }}</th><th>Estado</th><th>Acciones</th></tr></thead><tbody>
@foreach($records as $record)
<tr><td><a class="table-primary" href="{{ route('admin.'.$kind.'.show', [$record, 'organization_id' => $record->organization_id]) }}">{{ $record->name }}</a>@if($kind === 'services')<span class="table-secondary">{{ $record->staffMembers->pluck('name')->join(', ') ?: 'Sin profesionales' }}</span>@endif</td><td>{{ $record->organization->name }}<span class="table-secondary">{{ $record->branch?->name ?? 'General' }}</span></td><td>@if($kind === 'services'){{ $record->duration_minutes }} min <span class="table-secondary">{{ $record->price !== null ? '$'.number_format((float) $record->price, 2).' MXN' : 'Precio no definido' }}</span>@else {{ $record->services->pluck('name')->join(', ') ?: 'Sin servicios' }} @endif</td><td><x-admin.badge :status="$record->is_active ? 'active' : 'inactive'" /></td><td>@include('admin.agenda.resources.actions')</td></tr>
@endforeach
</tbody></table></div>
<div class="mobile-cards">@foreach($records as $record)<article class="record-card"><div class="record-top"><h2 class="record-title">{{ $record->name }}</h2><x-admin.badge :status="$record->is_active ? 'active' : 'inactive'" /></div><p class="record-meta">{{ $record->organization->name }} · {{ $record->branch?->name ?? 'General' }}</p><p>@if($kind === 'services'){{ $record->duration_minutes }} min · {{ $record->price !== null ? '$'.number_format((float) $record->price, 2).' MXN' : 'Precio no definido' }}<br><small>{{ $record->staffMembers->pluck('name')->join(', ') ?: 'Sin profesionales' }}</small>@else {{ $record->services->pluck('name')->join(', ') ?: 'Sin servicios' }} @endif</p>@include('admin.agenda.resources.actions')</article>@endforeach</div>
<div class="pagination">{{ $records->links() }}</div>
@endif
@endsection
