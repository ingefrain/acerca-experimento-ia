@extends('layouts.admin')
@section('title','Seguimientos')
@section('subtitle','Próximas acciones internas del equipo ACERCA con cada cliente')
@section('content')
<link rel="stylesheet" href="{{ asset('assets/admin/operations-tables.css') }}?v={{ filemtime(public_path('assets/admin/operations-tables.css')) }}">
<div class="operations-page">
<nav class="operations-navigation" aria-label="Clientes y seguimientos"><a class="btn btn-secondary" href="{{ route('admin.clients.index') }}">Clientes</a><span aria-current="page">Seguimientos</span></nav>
@include('admin.agenda.errors')
<details class="operations-filters"><summary><strong>Filtros</strong><span class="muted">{{ $followups->total() }} {{ $followups->total() === 1 ? 'seguimiento' : 'seguimientos' }}</span>@if(request()->filled('organization_id') || request('status','pending') !== 'pending')<span class="badge">Filtros aplicados</span>@endif</summary>
<form method="GET" action="{{ route('admin.operations.followups') }}">
<label>Cliente<select name="organization_id"><option value="">Todos</option>@foreach($organizations as $organization)<option value="{{ $organization->id }}" @selected(request('organization_id')==$organization->id)>{{ $organization->name }}</option>@endforeach</select></label>
<label>Estado<select name="status">@foreach(['pending'=>'Pendientes','due'=>'Para hoy o atrasados','completed'=>'Completados'] as $value=>$label)<option value="{{ $value }}" @selected(request('status','pending')===$value)>{{ $label }}</option>@endforeach</select></label>
<div class="actions"><button type="submit">Filtrar</button><a class="btn btn-ghost" href="{{ route('admin.operations.followups') }}">Limpiar</a></div>
</form></details>
@if($followups->isNotEmpty())
<div class="operations-table-scroll" role="region" aria-label="Seguimientos, tabla con desplazamiento horizontal" tabindex="0">
<table class="operations-table followups-table"><caption>Próximas acciones con clientes</caption><thead><tr>@foreach(['Cliente','Contacto / contexto','Seguimiento','Fecha','Estado'] as $column)<th scope="col">{{ $column }}</th>@endforeach</tr></thead><tbody>
@foreach($followups as $followup)
@php
    $contact = collect([$followup->organization->contact_name, $followup->organization->email])->filter(fn($value) => filled($value))->implode(' · ');
    $due = $followup->due_date->toDateString();
    $today = now(config('acerca.timezone'))->toDateString();
    $state = $followup->completed_at ? 'Completado' : ($due < $today ? 'Atrasado' : ($due === $today ? 'Hoy' : 'Pendiente'));
    $tone = $followup->completed_at ? 'health-healthy' : ($due < $today ? 'charge-overdue' : 'charge-pending');
@endphp
<tr>
<td><a href="{{ route('admin.organizations.show',[$followup->organization_id,'section'=>'followup']) }}#client-followups">{{ $followup->organization->name }}</a></td>
<td>{{ $contact ?: 'Sin contacto' }}</td>
<td><p class="followup-note">{{ $followup->note }}</p><small>Creó {{ $followup->author?->name ?? 'Usuario retirado' }} · {{ $followup->created_at->setTimezone(config('acerca.timezone'))->format('d/m/Y H:i') }}</small></td>
<td class="date">{{ $followup->due_date->format('d/m/Y') }}</td>
<td><div class="table-actions"><span class="badge {{ $tone }}">{{ $state }}</span>
@if($followup->completed_at)<small>Completó {{ $followup->completedBy?->name ?? 'Usuario retirado' }} · {{ $followup->completed_at->setTimezone(config('acerca.timezone'))->format('d/m/Y H:i') }}</small>
@else<form method="POST" action="{{ route('admin.operations.followups.complete',[$followup->organization_id,$followup]) }}">
@formStart(hash('sha256', (route('admin.operations.followups.complete',[$followup->organization_id,$followup])).'|resources/views/admin/operations/followups.blade.php:0'))
@csrf @method('PATCH')<button class="btn btn-secondary" type="submit">Marcar completado</button></form>@endif
</div></td>
</tr>
@endforeach
</tbody></table></div>
<div class="operations-pagination"><span>Mostrando {{ $followups->firstItem() }}–{{ $followups->lastItem() }} de {{ $followups->total() }} seguimientos</span>{{ $followups->links() }}</div>
@else
<x-admin.empty-state :title="request('status') === 'completed' ? 'No hay seguimientos completados con estos filtros.' : 'No hay seguimientos pendientes.'" description="Los seguimientos te ayudan a recordar la próxima acción con cada cliente. Puedes programarlos desde el detalle del cliente." icon="calendar" />
@endif
</div>
@endsection
