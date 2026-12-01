@extends('layouts.admin')
@section('title', ($record->exists ? 'Editar ' : 'Crear ').($kind === 'services' ? 'servicio' : 'profesional'))
@section('content')
@if($kind === 'staff') @include('admin.agenda.staff-capacity') @endif
@include('admin.agenda.errors')
@can('operate')<form class="card" method="POST" action="{{ $record->exists ? route('admin.'.$kind.'.update', $record) : route('admin.'.$kind.'.store') }}">
@formStart(hash('sha256', ($record->exists ? route('admin.'.$kind.'.update', $record) : route('admin.'.$kind.'.store')).'|resources/views/admin/agenda/resources/form.blade.php:0'))
<p class="form-required-note">* Campos obligatorios. Los demás son opcionales.</p>

@include('admin.agenda.staff-deactivation')
@csrf @if($record->exists) @method('PUT') @endif
<div class="grid">
    <div><label for="organization_id">Organización *</label><select id="organization_id" name="organization_id" required @disabled($record->exists) @fieldAttributes('organization_id', true)><option value="" @selected($formState->hasOld('organization_id') ? (string) $formState->old('organization_id') === (string) ('') : (false))>Selecciona</option>@foreach($organizations as $organization)<option value="{{ $organization->id }}"  @selected($formState->hasOld('organization_id') ? (string) $formState->old('organization_id') === (string) (($organization->id)) : ($formState->old('organization_id', $record->organization_id) == $organization->id))>{{ $organization->name }}</option>@endforeach</select>@fieldError('organization_id')@if($record->exists)<input type="hidden" name="organization_id" value="{{ $record->organization_id }}"><small>La organización se conserva después de crear el recurso.</small>@endif</div>
    <div><label for="branch_id">Sucursal</label><select id="branch_id" name="branch_id" @fieldAttributes('branch_id', true)><option value="" @selected($formState->hasOld('branch_id') ? (string) $formState->old('branch_id') === (string) ('') : (false))>General de la organización</option>@foreach($branches as $branch)<option value="{{ $branch->id }}" data-organization="{{ $branch->organization_id }}"  @selected($formState->hasOld('branch_id') ? (string) $formState->old('branch_id') === (string) (($branch->id)) : ($formState->old('branch_id', $record->branch_id) == $branch->id))>{{ $branch->organization->name }} · {{ $branch->name }}</option>@endforeach</select>@fieldError('branch_id')</div>
    <div><label for="name">Nombre *</label><input id="name" name="name" maxlength="255" value="{{ $formState->old('name', $record->name) }}" required @fieldAttributes('name', true)>@fieldError('name')</div>
    <div><x-admin.switch :required="true" :form-state="$formState" name="is_active" label="Estado" :checked="$formState->old('is_active', $record->is_active ?? true)" id="is_active" on="Activo" off="Inactivo" /></div>
    @if($kind === 'services')
    <div><label for="duration_minutes">Duración en minutos *</label><input id="duration_minutes" name="duration_minutes" type="number" min="1" max="1440" value="{{ $formState->old('duration_minutes', $record->duration_minutes ?? 30) }}" required @fieldAttributes('duration_minutes', true)>@fieldError('duration_minutes')</div>
    <div><label for="price">Precio MXN (opcional)</label><input id="price" name="price" type="number" step="0.01" min="0" max="99999999.99" value="{{ $formState->old('price', $record->price) }}" @fieldAttributes('price', true)>@fieldError('price')</div>
    @else
    <div><label for="email">Email (opcional)</label><input id="email" name="email" type="email" value="{{ $formState->old('email', $record->email) }}" @fieldAttributes('email', true)>@fieldError('email')</div>
    <div><label for="phone">Teléfono (opcional)</label><input id="phone" name="phone" maxlength="40" value="{{ $formState->old('phone', $record->phone) }}" type="tel" @fieldAttributes('phone', true)>@fieldError('phone')</div>
    @endif
</div>
@php($textField = $kind === 'services' ? 'description' : 'bio')
<label for="{{ $textField }}">{{ $kind === 'services' ? 'Descripción' : 'Biografía' }}</label><textarea id="{{ $textField }}" name="{{ $textField }}" maxlength="5000" @fieldAttributes(($textField), true)>{{ $formState->old($textField, $record->$textField) }}</textarea>@fieldError(($textField))
<fieldset class="agenda-assignments"><legend>{{ $kind === 'services' ? 'Profesionales asignados' : 'Servicios asignados' }}</legend><p class="muted">Sólo se permiten recursos de la misma organización y sucursales compatibles.</p>
@forelse($options as $option)
<label data-assignment data-organization="{{ $option->organization_id }}" data-branch="{{ $option->branch_id }}"><input type="checkbox" name="assigned_ids[]" value="{{ $option->id }}" @checked(in_array($option->id, $formState->old('assigned_ids', $errors->any() ? [] : $assigned))) @fieldAttributes('assigned_ids[]', false)>@fieldError('assigned_ids[]') {{ $option->name }} <small>· {{ $option->organization->name }} / {{ $option->branch?->name ?? 'General' }}</small></label>
@empty<p>Crea primero {{ $kind === 'services' ? 'un profesional' : 'un servicio' }}. Puedes asignarlo después.</p>@endforelse
</fieldset>
<div class="actions form-actions"><button type="submit">Guardar</button><a class="btn btn-secondary" href="{{ route('admin.'.$kind.'.index', $record->organization_id ? ['organization_id' => $record->organization_id] : []) }}">Volver</a>@if($record->organization_id)<a class="btn btn-ghost" href="{{ route('admin.appointments.setup', ['organization_id' => $record->organization_id]) }}">Asistente de Agenda</a>@endif</div>
</form>@endcan
<script>
(() => {
    const organization = document.getElementById('organization_id'), branch = document.getElementById('branch_id');
    function filter() {
        branch.querySelectorAll('[data-organization]').forEach(option => { option.hidden = option.disabled = option.dataset.organization !== organization.value; if (option.disabled && option.selected) branch.value = ''; });
        document.querySelectorAll('[data-assignment]').forEach(label => {
            const incompatible = label.dataset.organization !== organization.value || (branch.value && label.dataset.branch && label.dataset.branch !== branch.value);
            label.hidden = Boolean(incompatible);
            label.querySelector('input').disabled = Boolean(incompatible);
        });
    }
    organization.addEventListener('change', filter); branch.addEventListener('change', filter); filter();
})();
</script>
@endsection
