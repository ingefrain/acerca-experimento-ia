@extends('layouts.admin')
@section('title', $organization->exists ? 'Editar organización' : 'Nueva organización')
@section('subtitle', 'Datos del cliente o negocio')
@section('content')
@include('admin.agenda.errors')
@if($organization->exists ? \Illuminate\Support\Facades\Gate::allows('update', $organization) : \Illuminate\Support\Facades\Gate::allows('commercial-action', 'admin.organizations.store'))
<form class="card" method="POST" action="{{ $organization->exists ? route('admin.organizations.update', $organization) : route('admin.organizations.store') }}">
@formStart(hash('sha256', ($organization->exists ? route('admin.organizations.update', $organization) : route('admin.organizations.store')).'|resources/views/admin/organizations/form.blade.php:details'))
<p class="form-required-note">* Campos obligatorios. Los demás son opcionales.</p>
@csrf @if($organization->exists) @method('PUT') @endif
<input type="hidden" name="intent" value="details">
<h2>Información general</h2><p class="muted">Completa los datos de contacto y el estado de la organización.</p>
@if(!$organization->exists)@include('admin.onboarding.acquisition')@endif
@if($organization->exists)
<div class="notice"><strong>Dirección pública</strong><p class="public-url"><a href="{{ route('booking.show', $organization->slug) }}" target="_blank" rel="noopener noreferrer">{{ route('booking.show', $organization->slug) }}</a></p><p>Esta dirección identifica públicamente el negocio y puede estar vinculada a códigos QR, NFC y otros materiales físicos.</p></div>
@else
<div class="notice"><strong>Dirección pública automática</strong><p>Se generará a partir del nombre del negocio y no cambiará cuando el nombre se edite posteriormente.</p></div>
@endif
<div class="grid">
@foreach(['name'=>'Nombre', 'business_type'=>'Tipo de negocio', 'contact_name'=>'Contacto', 'phone'=>'Teléfono', 'email'=>'Correo electrónico'] as $field=>$label)
<div><label for="{{ $field }}">{{ $label }}{{ $field === 'name' ? ' *' : '' }}</label><input id="{{ $field }}" name="{{ $field }}" value="{{ $formState->old($field, $organization->$field) }}" type="{{ $field === 'email' ? 'email' : ($field === 'phone' ? 'tel' : 'text') }}" @required($field === 'name') @fieldAttributes(($field), true)>@fieldError(($field))</div>
@endforeach
</div>
<label for="address">Dirección</label><textarea id="address" name="address" @fieldAttributes('address', true)>{{ $formState->old('address', $organization->address) }}</textarea>@fieldError('address')
@can('internal')<label for="notes">Notas internas</label><textarea id="notes" name="notes" @fieldAttributes('notes', true)>{{ $formState->old('notes', $organization->notes) }}</textarea>@fieldError('notes')
<x-admin.switch :required="true" :form-state="$formState" name="is_active" label="Estado" :checked="$formState->old('is_active', $organization->is_active ?? true)" id="is_active" on="Activa" off="Inactiva" />
@else<input type="hidden" name="is_active" value="{{ (int) $organization->is_active }}">@endcan
<div class="actions form-actions"><button type="submit">Guardar</button><x-admin.button variant="secondary" :href="$organization->exists ? route('admin.organizations.show', $organization) : route('admin.organizations.index')">Cancelar</x-admin.button></div>
</form>
@if($organization->exists)
@can('internal')
<details class="card">
<summary><strong>Acción avanzada · Dirección pública</strong></summary>
<form method="POST" action="{{ route('admin.organizations.update', $organization) }}" data-confirm="Estás cambiando la dirección pública de esta organización. Los códigos QR, enlaces o dispositivos NFC que utilicen la dirección anterior podrían dejar de funcionar. ¿Deseas continuar?">
@formStart(hash('sha256', route('admin.organizations.update', $organization).'|resources/views/admin/organizations/form.blade.php:slug'))
@csrf @method('PUT')
<input type="hidden" name="intent" value="slug">
<x-admin.alert variant="warning"><strong>Cambiar el slug puede afectar enlaces públicos, códigos QR, NFC y materiales físicos ya entregados.</strong><p>La dirección anterior dejará de resolver la agenda y documentos legales de esta organización.</p></x-admin.alert>
<label for="slug">Slug público *</label><input id="slug" name="slug" value="{{ $formState->old('slug', $organization->slug) }}" required maxlength="255" pattern="[A-Za-z0-9_-]+" @fieldAttributes('slug', true)>@fieldError('slug')
<label><input type="checkbox" name="slug_change_confirmed" value="1" required @checked($formState->old('slug_change_confirmed'))> Confirmo que revisé el impacto sobre enlaces, códigos QR, NFC y materiales físicos.</label>@fieldError('slug_change_confirmed')
<div class="actions form-actions"><x-admin.button variant="secondary" :href="route('admin.organizations.edit', $organization)">Cancelar</x-admin.button><button type="submit">Cambiar dirección pública</button></div>
</form>
</details>
@endcan
@endif
@endif
@endsection
