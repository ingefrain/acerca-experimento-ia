@extends('layouts.labor-admin')
@section('title','Accesos laborales por usuario')
@section('labor-content')
<div data-admin-region><header class="admin-view-header"><div><h1>Accesos laborales</h1><p>Incorporación comprobada · organiza el acceso por persona. Incorporar no concede acceso a expedientes.</p></div><div class="admin-view-actions"><button type="button" class="btn" data-dialog-open="assign-profile">Asignar perfil de facultades</button></div></header>
<form method="GET" action="{{ route('labor.flow.onboarding',$org) }}" class="admin-view-filters" data-admin-filter><label>Buscar nombre o usuario<input type="search" name="q" maxlength="120" value="{{ request('q') }}"></label><button>Buscar</button></form>
<div class="table-responsive"><table class="admin-table"><thead><tr><th>Persona</th><th>Resumen efectivo</th><th>Ámbitos</th><th>Estado</th><th>Vigencias</th></tr></thead><tbody>
@forelse($users as $person)<tr data-navigable-row><td><a data-row-link href="{{ route('labor.flow.access.user',[$org,$person->id]) }}">{{ $person->name }}</a><small>{{ $person->username }}</small></td><td data-label="Resumen efectivo">@foreach($person->access_groups as $g)<div>{{ $g['profile'] }}</div>@endforeach</td><td data-label="Ámbitos">@foreach($person->access_groups as $g)<div>{{ $g['label'] }}</div>@endforeach</td><td data-label="Estado">{{ $person->access_status }}<small>{{ $person->access_count }} facultades distintas efectivas</small></td><td data-label="Vigencias">@if($person->expiry_first)Primer vencimiento: {{ $person->expiry_first }} UTC @if($person->expiry_last!==$person->expiry_first)<small>Otras concesiones hasta {{ $person->expiry_last }} UTC</small>@endif @else Sin vigencia efectiva @endif</td></tr>@empty<tr><td colspan="5">No hay usuarios con concesiones para esta búsqueda.</td></tr>@endforelse
</tbody></table></div><div data-pagination>{{ $users->onEachSide(1)->links() }}</div>
@include('labor.flow.access-form')</div>
@endsection
