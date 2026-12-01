@extends('layouts.admin')
@section('title', 'Mi cuenta')
@section('content')
<div class="card"><h2>{{ auth()->user()->name }}</h2><p>{{ auth()->user()->email }}</p><p>{{ auth()->user()->isCommercialExecutive() ? 'Equipo interno ACERCA · Ejecutivo comercial' : (auth()->user()->is_super_admin ? 'Equipo interno ACERCA · Super administrador' : 'Portal cliente') }}</p></div>
@if(!auth()->user()->is_super_admin && !auth()->user()->isCommercialExecutive() && $memberships->count() > 1)
<div class="card" id="change-company"><h2>Cambiar empresa</h2><form action="{{ route('admin.context') }}" method="POST">
@formStart(hash('sha256', (route('admin.context')).'|resources/views/admin/saas/account.blade.php:0'))
<p class="form-required-note">* Campos obligatorios. Los demás son opcionales.</p>
@csrf<label for="context-org">Empresa</label><select id="context-org" name="organization_id" @fieldAttributes('organization_id', true)>@foreach($memberships as $organization)<option value="{{ $organization->id }}"  @selected($formState->hasOld('organization_id') ? (string) $formState->old('organization_id') === (string) (($organization->id)) : (app(\App\Tenancy\OrganizationContext::class)->id() === $organization->id))>{{ $organization->name }} · {{ \App\Http\Controllers\Admin\MemberController::ROLES[$organization->pivot->role] ?? 'Sin permiso' }}</option>@endforeach</select>@fieldError('organization_id')<p><button type="submit">Cambiar empresa</button></p></form></div>
@endif
<section class="card"><h2>Privacidad y acceso</h2><p>Consulta tus datos personales y las opciones de cierre de cuenta.</p><div class="actions">
<a class="btn btn-secondary" href="{{ route('admin.privacy.show') }}">Privacidad y datos personales</a>
<form method="POST" action="{{ route('logout') }}">@csrf<button type="submit" class="btn btn-secondary">Cerrar sesión</button></form>
</div></section>
@can('internal')
<section class="card"><h2>Invitar Ejecutivo comercial</h2><p>Acceso comercial limitado. La persona define su contraseña mediante activación.</p>
<form class="commercial-invitation-form" method="POST" action="{{ route('admin.account.commercial-invitations') }}">
@formStart('commercial-executive-invitation') @csrf
<div class="commercial-invitation-field"><label for="executive-name">Nombre *</label><input id="executive-name" name="name" required maxlength="255" value="{{ $formState->old('name') }}" @fieldAttributes('name', true)>@fieldError('name')</div>
<div class="commercial-invitation-field"><label for="executive-email">Correo electrónico *</label><input id="executive-email" name="email" type="email" required maxlength="255" value="{{ $formState->old('email') }}" @fieldAttributes('email', true)>@fieldError('email')</div>
<button type="submit">Enviar invitación</button></form></section>
@endcan
@endsection
