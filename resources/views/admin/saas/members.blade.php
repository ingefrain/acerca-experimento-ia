@extends('layouts.admin')
@section('title', 'Usuarios · '.$organization->name)
@section('subtitle', 'Accesos y activaciones de este negocio')
@section('content')
@include('admin.agenda.errors')
<div class="page-intro"><div><h2>Personas con acceso</h2><p>Cada persona define su contraseña mediante un enlace privado.</p></div><a class="btn btn-secondary" href="{{ auth()->user()->is_super_admin ? route('admin.organizations.show',$organization) : route('admin.my-business.show') }}">Volver al negocio</a></div>
@php($roles = auth()->user()->can('commercial-action', 'admin.members.store') ? \App\Http\Controllers\Admin\MemberController::ROLES : array_intersect_key(\App\Http\Controllers\Admin\MemberController::ROLES,array_flip(['organization_editor','organization_viewer'])))
@forelse($members as $member)
@php($mayManage = !auth()->user()->isCommercialExecutive() && $member->id!==auth()->id() && (auth()->user()->is_super_admin || $member->pivot->role!=='organization_admin'))
<article class="card member-card"><div class="section-heading"><div><h3>{{ $member->name }}</h3><p class="url">{{ $member->email }}</p></div><span class="badge">{{ $member->activation_pending ? 'Activación pendiente' : 'Cuenta activada' }}</span></div>
@if($mayManage)
<form method="POST" action="{{ route('admin.members.update',[$organization,$member->id]) }}">
@formStart(hash('sha256', (route('admin.members.update',[$organization,$member->id])).'|resources/views/admin/saas/members.blade.php:0'))
<p class="form-required-note">* Campos obligatorios. Los demás son opcionales.</p>
@csrf @method('PATCH')
<div class="grid"><div><label for="role-{{ $member->id }}">Rol *</label><select id="role-{{ $member->id }}" name="role" required @fieldAttributes('role', true)>@foreach($roles as $role=>$label)<option value="{{ $role }}"  @selected($formState->hasOld('role') ? (string) $formState->old('role') === (string) (($role)) : ($member->pivot->role===$role))>{{ $label }}</option>@endforeach</select>@fieldError('role')</div><div><x-admin.switch :required="true" :form-state="$formState" name="is_active" label="Acceso al negocio" id="active-{{ $member->id }}" :checked="$member->pivot->is_active" on="Activo" off="Inactivo" /></div></div><p><button type="submit">Guardar acceso</button></p></form>
@else
<p>{{ \App\Http\Controllers\Admin\MemberController::ROLES[$member->pivot->role] ?? 'Sin rol' }} · {{ $member->pivot->is_active ? 'Acceso activo' : 'Acceso inactivo' }}</p><p class="muted">{{ $member->id===auth()->id() ? 'Tu acceso debe gestionarlo el equipo de ACERCA.' : 'Los administradores del negocio son gestionados por ACERCA.' }}</p>
@endif
@if($activation = $member->latestActivation)
<p class="muted">Último enlace: creado {{ $activation->created_at->setTimezone(config('acerca.timezone'))->format('d/m/Y H:i') }} · vence {{ $activation->expires_at->setTimezone(config('acerca.timezone'))->format('d/m/Y H:i') }}<br>{{ $activation->used_at ? 'Utilizado el '.$activation->used_at->setTimezone(config('acerca.timezone'))->format('d/m/Y H:i') : ($activation->revoked_at ? 'Revocado' : ($activation->expires_at->isPast() ? 'Vencido' : 'Pendiente de uso')) }}</p>
@endif
@if(($mayManage || auth()->user()->can('commercial-action', 'admin.members.activation')) && $member->activation_pending)
@if($member->pivot->is_active && $organization->is_active && $member->is_active)
<form method="POST" action="{{ route('admin.members.activation',[$organization,$member->id]) }}">
@formStart(hash('sha256', (route('admin.members.activation',[$organization,$member->id])).'|resources/views/admin/saas/members.blade.php:1'))
@csrf<button class="btn btn-secondary" type="submit">{{ $member->latestActivation ? 'Regenerar enlace de activación' : 'Crear enlace de activación' }}</button></form>
@else<p class="muted">Activa el acceso y el negocio para generar un enlace.</p>@endif
@endif
@if($mayManage)<form class="member-remove" method="POST" action="{{ route('admin.members.destroy',[$organization,$member->id]) }}" onsubmit="return confirm('¿Retirar el acceso a este negocio?')">
@formStart(hash('sha256', (route('admin.members.destroy',[$organization,$member->id])).'|resources/views/admin/saas/members.blade.php:2'))
@csrf @method('DELETE')<button class="btn btn-ghost" type="submit">Quitar acceso</button></form>@endif
</article>
@empty<x-admin.empty-state title="Este negocio todavía no tiene usuarios" description="Crea su primer acceso mediante una invitación privada." />@endforelse
<form class="card" method="POST" action="{{ route('admin.members.store',$organization) }}">
@formStart(hash('sha256', (route('admin.members.store',$organization)).'|resources/views/admin/saas/members.blade.php:3'))
<p class="form-required-note">* Campos obligatorios. Los demás son opcionales.</p>
@csrf<h2>Crear usuario e invitar</h2><div class="grid"><div><label for="member-name">Nombre *</label><input id="member-name" name="name" value="{{ $formState->old('name') }}" maxlength="255" required @fieldAttributes('name', true)>@fieldError('name')</div><div><label for="member-email">Email *</label><input id="member-email" type="email" name="email" value="{{ $formState->old('email') }}" maxlength="255" required @fieldAttributes('email', true)>@fieldError('email')</div></div>
<label for="new-role">Rol *</label><select id="new-role" name="role" required @fieldAttributes('role', true)>@foreach($roles as $role=>$label)<option value="{{ $role }}"  @selected($formState->hasOld('role') ? (string) $formState->old('role') === (string) (($role)) : ($formState->old('role')===$role))>{{ $label }}</option>@endforeach</select>@fieldError('role')
<x-admin.switch :form-state="$formState" name="is_active" label="Acceso" :checked="$formState->old('is_active', '1') == '1'" id="new-access" on="Activo" off="Inactivo" /><p class="muted">No necesitas definir ni conocer su contraseña. Copia el enlace que aparecerá después de guardar y entrégalo de forma privada.</p><button type="submit">Crear usuario</button></form>
@can('commercial-action', 'admin.members.store')
<form class="card" method="POST" action="{{ route('admin.members.store',$organization) }}">
@formStart(hash('sha256', (route('admin.members.store',$organization)).'|resources/views/admin/saas/members.blade.php:4'))
<p class="form-required-note">* Campos obligatorios. Los demás son opcionales.</p>
@csrf<h2>Vincular una cuenta ya activada</h2><p class="muted">Su contraseña no cambia. Sólo se añade una membresía a este negocio.</p><label for="existing-user">Usuario *</label><select id="existing-user" name="user_id" required @fieldAttributes('user_id', true)><option value="" @selected($formState->hasOld('user_id') ? (string) $formState->old('user_id') === (string) ('') : (false))>Selecciona una cuenta</option>@foreach($assignableUsers as $user)<option value="{{ $user->id }}" @selected($formState->hasOld('user_id') ? (string) $formState->old('user_id') === (string) (($user->id)) : (false))>{{ $user->name }} · {{ $user->email }}</option>@endforeach</select>@fieldError('user_id')<label for="existing-role">Rol en este negocio *</label><select id="existing-role" name="role" required @fieldAttributes('role', true)>@foreach($roles as $role=>$label)<option value="{{ $role }}" @selected($formState->hasOld('role') ? (string) $formState->old('role') === (string) (($role)) : (false))>{{ $label }}</option>@endforeach</select>@fieldError('role')<p><button type="submit">Asignar acceso</button></p></form>
@endcan
@endsection

