@extends('layouts.admin')
@section('title','Invitaciones')
@section('subtitle','Usuarios y acceso · Enlaces de primer acceso')
@section('content')
<link rel="stylesheet" href="{{ asset('assets/admin/operations-tables.css') }}?v={{ filemtime(public_path('assets/admin/operations-tables.css')) }}">
<div class="operations-page">
@include('admin.agenda.errors')
<x-admin.alert>El enlace completo se muestra para copiarlo justo después de generarlo. Por seguridad no se puede recuperar desde su hash. Si no lo conservaste, genera uno nuevo: el anterior dejará de funcionar. No se envía correo automáticamente.</x-admin.alert>
<details class="operations-filters"><summary><strong>Filtros</strong><span class="muted">{{ $activations->total() }} {{ $activations->total() === 1 ? 'invitación' : 'invitaciones' }}</span>@if(request()->filled('organization_id') || request('status','unused') !== 'unused')<span class="badge">Filtros aplicados</span>@endif</summary>
<form method="GET" action="{{ route('admin.operations.activations') }}">
<label>Cliente<select name="organization_id"><option value="">Todos</option>@foreach($organizations as $organization)<option value="{{ $organization->id }}" @selected(request('organization_id')==$organization->id)>{{ $organization->name }}</option>@endforeach</select></label>
<label>Estado<select name="status">@foreach(['unused'=>'No usadas','valid'=>'Vigentes por fecha','expired'=>'Expiradas','used'=>'Usadas','revoked'=>'Revocadas','all'=>'Todas las creadas'] as $value=>$label)<option value="{{ $value }}" @selected(request('status','unused')===$value)>{{ $label }}</option>@endforeach</select></label>
<div class="actions"><button type="submit">Filtrar</button><a class="btn btn-ghost" href="{{ route('admin.operations.activations') }}">Limpiar</a></div>
</form></details>
@if($activations->isNotEmpty())
<div class="operations-table-scroll" role="region" aria-label="Invitaciones, tabla con desplazamiento horizontal" tabindex="0">
<table class="operations-table invitations-table"><caption>Invitaciones de acceso de usuarios</caption><thead><tr>@foreach(['Usuario / correo','Cliente','Estado','Creada','Expira','Acción'] as $column)<th scope="col">{{ $column }}</th>@endforeach</tr></thead><tbody>
@foreach($activations as $activation)
<tr>
<td><strong>{{ $activation->user->name }}</strong><small>{{ $activation->user->email }}</small></td>
<td><a href="{{ route('admin.members.index',$activation->organization_id) }}">{{ $activation->organization->name }}</a></td>
<td><span class="badge {{ $activation->used_at ? 'health-healthy' : ($activation->revoked_at ? '' : ($activation->expires_at->isPast() ? 'charge-overdue' : 'charge-pending')) }}">{{ $activation->used_at ? 'Usada' : ($activation->revoked_at ? 'Revocada' : ($activation->expires_at->isPast() ? 'Expirada' : 'Vigente por fecha')) }}</span>@if($activation->used_at)<small>Usada {{ $activation->used_at->setTimezone(config('acerca.timezone'))->format('d/m/Y H:i') }}</small>@endif</td>
<td class="date">{{ $activation->created_at->setTimezone(config('acerca.timezone'))->format('d/m/Y') }}<small>{{ $activation->created_at->setTimezone(config('acerca.timezone'))->format('H:i') }}</small></td>
<td class="date">{{ $activation->expires_at->setTimezone(config('acerca.timezone'))->format('d/m/Y') }}<small>{{ $activation->expires_at->setTimezone(config('acerca.timezone'))->format('H:i') }}</small></td>
<td><div class="table-actions"><a href="{{ route('admin.members.index',$activation->organization_id) }}">Ver acceso del usuario</a>
@if($activation->user->activation_pending && $activation->user->is_active && $activation->organization->is_active)<form method="POST" action="{{ route('admin.members.activation',[$activation->organization_id,$activation->user_id]) }}">
@formStart(hash('sha256', (route('admin.members.activation',[$activation->organization_id,$activation->user_id])).'|resources/views/admin/operations/activations.blade.php:0'))
@csrf<button class="btn btn-secondary" type="submit">Generar nuevo enlace</button></form>@endif</div></td>
</tr>
@endforeach
</tbody></table></div>
<p class="muted">El acceso también requiere que el usuario y su membresía sigan activos.</p>
<div class="operations-pagination"><span>Mostrando {{ $activations->firstItem() }}–{{ $activations->lastItem() }} de {{ $activations->total() }} invitaciones</span>{{ $activations->links() }}</div>
@else
<x-admin.empty-state title="Sin invitaciones" description="No hay invitaciones con estos filtros. Crea un cliente o invita a un usuario desde su negocio." />
@endif
</div>
@endsection
