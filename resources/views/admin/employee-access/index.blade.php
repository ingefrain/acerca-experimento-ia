@extends('layouts.admin')
@section('title', 'Accesos laborales')
@section('body-class', 'employee-management')
@section('styles')<link rel="stylesheet" href="{{ asset('assets/employee/portal.css') }}">@endsection
@section('content')
<div class="page-intro"><div><h2>{{ $organization->name }}</h2><p>Administra exclusivamente las concesiones personales de esta organización.</p></div></div>
@if(\App\Identity\IdentitySupport::enabled())<p><a class="btn" href="{{ route('admin.employee-access.invitations') }}">Invitar o recuperar acceso</a></p>@endif
@if($errors->any())<div role="alert"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
<section class="card"><h2>Proponer acceso personal</h2><p class="muted">Sólo aparecen cuentas activas ya vinculadas a esta organización. El titular deberá aceptar desde su propia sesión.</p>
@if($candidates->isNotEmpty())
<form method="POST" action="{{ route('admin.employee-access.store') }}">@csrf<input type="hidden" name="organization_id" value="{{ $organization->id }}"><label for="access-user">Cuenta vinculada</label><select id="access-user" name="user_id" required><option value="">Selecciona una cuenta</option>@foreach($candidates as $candidate)<option value="{{ $candidate->id }}">{{ $candidate->name }}</option>@endforeach</select><label class="employee-check"><input type="checkbox" name="confirm" value="1" required> Confirmo que esta persona debe tener acceso personal a {{ $organization->name }}.</label><button type="submit">Proponer acceso</button></form>
@else<p>No hay cuentas vinculadas pendientes de concesión.@if(\App\Identity\IdentitySupport::enabled()) Puedes incorporar una persona mediante una invitación personal.@else La incorporación de nuevas cuentas estará disponible en una etapa posterior.@endif</p>@endif
</section>
@forelse($grants as $grant)
<section class="card employee-grant"><div><h2>{{ $grant->user->name }}</h2><span class="employee-status">{{ \App\Models\EmployeeAccessGrant::LABELS[$grant->status] }}</span><p class="muted">Actualizado: {{ $grant->state_changed_at->timezone(config('acerca.timezone'))->format('d/m/Y H:i') }}</p></div>
<details><summary>Gestionar acceso de {{ $grant->user->name }}</summary>
<form method="POST" action="{{ route('admin.employee-access.update', $grant->id) }}">@csrf @method('PATCH')<input type="hidden" name="organization_id" value="{{ $organization->id }}"><input type="hidden" name="revision" value="{{ $grant->revision }}">
<label for="state-{{ $grant->id }}">Cambiar acceso en {{ $organization->name }}</label><select id="state-{{ $grant->id }}" name="status" required><option value="">Selecciona una acción</option>
@if(in_array($grant->status, ['historical','withdrawn','security_revoked']))<option value="pending_acceptance">Solicitar nueva aceptación</option>@endif
@if($grant->status === 'active')<option value="historical">Conservar sólo acceso histórico</option>@endif
@if(in_array($grant->status, ['active','historical','pending_acceptance']))<option value="withdrawn">Retirar acceso personal</option><option value="security_revoked">Revocar por seguridad</option>@endif
</select><p class="employee-note">Sólo afecta esta concesión. La cuenta, las membresías administrativas y otras organizaciones se conservan.</p><label class="employee-check"><input type="checkbox" name="confirm" value="1" required> Confirmo el cambio de acceso de {{ $grant->user->name }} en {{ $organization->name }}.</label><button type="submit">Confirmar cambio</button></form></details>
</section>
@empty<section class="card"><p>No hay concesiones personales en esta organización.</p></section>@endforelse
{{ $grants->links() }}
@endsection
