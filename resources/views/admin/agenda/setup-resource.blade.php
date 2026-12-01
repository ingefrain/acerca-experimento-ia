@php($identity = 'agenda-'.$kind.'-'.($record->id ?? 'new'))
<form class="agenda-context-form" method="POST" action="{{ $record->exists ? route('admin.'.$kind.'.update', $record) : route('admin.'.$kind.'.store') }}" data-agenda-edit>
@formStart($identity)
@include('admin.agenda.staff-deactivation')
@csrf @if($record->exists) @method('PUT') @endif
@include('admin.agenda.setup-context')
<div class="grid">
<label>Nombre * <input name="name" maxlength="255" value="{{ $formState->old('name', $record->name) }}" required @fieldAttributes('name', false)>@fieldError('name')</label>
@if($kind === 'services')<label>Duración (minutos) * <input type="number" name="duration_minutes" min="1" max="1440" value="{{ $formState->old('duration_minutes', $record->duration_minutes ?? 30) }}" required @fieldAttributes('duration_minutes', false)>@fieldError('duration_minutes')</label>@endif
<div>
@include('admin.agenda.setup-branch', ['branchLabel' => 'Sucursal', 'branchOptions' => ['' => 'General de la organización'] + $branches->pluck('name', 'id')->all(), 'branchValue' => $formState->old('branch_id', $record->exists ? $record->branch_id : $branchId)])
@fieldError('branch_id')
</div>
<x-admin.switch name="is_active" label="Estado" :checked="$record->is_active ?? true" :form-state="$formState" :id="$identity.'-active'" on="Activo" off="Inactivo" />
</div>
<fieldset class="agenda-assignments"><legend>{{ $kind === 'services' ? 'Profesionales que lo atienden' : 'Servicios que atiende' }}</legend>
@php($assigned = $formState->active() && session()->hasOldInput() ? old('assigned_ids', []) : ($record->exists ? $record->{$kind === 'services' ? 'staffMembers' : 'services'}->modelKeys() : []))
@forelse($options as $option)<label><input type="checkbox" name="assigned_ids[]" value="{{ $option->id }}" @checked(in_array($option->id, $assigned))> {{ $option->name }}{{ $kind === 'staff' ? ' — '.$option->duration_minutes.' min' : '' }}{{ $option->is_active ? '' : ' · Inactivo' }}</label>@empty<p class="muted">Puedes asignarlos después de crearlos.</p>@endforelse
@fieldError('assigned_ids')</fieldset>
<details data-editor id="{{ $identity }}-additional"><summary>Más datos (opcional)</summary>
@if($kind === 'services')<label>Precio MXN <input name="price" type="number" min="0" max="99999999.99" step="0.01" value="{{ $formState->old('price', $record->price) }}">@fieldError('price')</label>
@else<div class="grid"><label>Email <input name="email" type="email" value="{{ $formState->old('email', $record->email) }}">@fieldError('email')</label><label>Teléfono <input name="phone" type="tel" value="{{ $formState->old('phone', $record->phone) }}">@fieldError('phone')</label></div>@endif
@php($textField = $kind === 'services' ? 'description' : 'bio')
<label>{{ $kind === 'services' ? 'Descripción' : 'Biografía' }} <textarea name="{{ $textField }}" maxlength="5000">{{ $formState->old($textField, $record->$textField) }}</textarea>@fieldError($textField)</label></details>
<div class="form-actions"><button type="submit">{{ $kind === 'services' ? 'Guardar servicio' : 'Guardar profesional y servicios' }}</button></div>
</form>
