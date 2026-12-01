@extends('layouts.employee')
@section('title', 'Mis organizaciones')
@section('content')
<div class="employee-heading"><div><p class="employee-eyebrow">TU ACCESO PERSONAL</p><h1>Mis organizaciones</h1><p>Elige el espacio que deseas consultar. Tus permisos se mantienen separados.</p></div></div>
@forelse($grants as $grant)
<section class="card employee-organization"><div><h2>{{ $grant->organization->name }}</h2><p><span class="employee-status">{{ \App\Models\EmployeeAccessGrant::LABELS[$grant->status] }}</span></p><p class="muted">{{ $grant->status === 'pending_acceptance' ? 'Revisa y acepta la concesión desde tu propia cuenta.' : 'Perfil personal de esta organización.' }}</p></div><form method="POST" action="{{ route('employee.context') }}">@csrf<input type="hidden" name="organization_id" value="{{ $grant->organization_id }}"><button type="submit">{{ $grant->status === 'pending_acceptance' ? 'Revisar acceso' : 'Entrar' }}<span class="sr-only"> a {{ $grant->organization->name }}</span></button></form></section>
@empty
<section class="card"><h2>No tienes accesos personales disponibles</h2><p>Contacta al responsable de tu organización si necesitas revisar una concesión.</p></section>
@endforelse
@endsection
