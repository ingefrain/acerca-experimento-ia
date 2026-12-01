@extends('layouts.admin')
@section('title', $link->exists ? 'Editar Smart Link' : 'Nuevo Smart Link')
@section('subtitle', 'Configura el destino y la tarjeta NFC o QR')
@section('content')
@can('operate')<form class="card" method="POST" action="{{ $link->exists ? route('admin.smart-links.update', $link) : route('admin.smart-links.store') }}">
@formStart(hash('sha256', ($link->exists ? route('admin.smart-links.update', $link) : route('admin.smart-links.store')).'|resources/views/admin/smart-links/form.blade.php:0'))
<p class="form-required-note">* Campos obligatorios. Los demás son opcionales.</p>

    @csrf @if($link->exists) @method('PUT') @endif
    <h2>Información del enlace</h2><p class="muted">Asocia el enlace a un negocio y define su destino público.</p>
    <div class="grid">
        <div><label for="organization_id">Organización *</label><select id="organization_id" name="organization_id" required @fieldAttributes('organization_id', true)><option value="" @selected($formState->hasOld('organization_id') ? (string) $formState->old('organization_id') === (string) ('') : (false))>Selecciona una organización</option>@foreach($organizations as $organization)<option value="{{ $organization->id }}"  @selected($formState->hasOld('organization_id') ? (string) $formState->old('organization_id') === (string) (($organization->id)) : ($formState->old('organization_id', $link->organization_id) == $organization->id))>{{ $organization->name }}</option>@endforeach</select>@fieldError('organization_id')</div>
        <div><label for="branch_id">Sucursal opcional</label><select id="branch_id" name="branch_id" @fieldAttributes('branch_id', true)><option value="" @selected($formState->hasOld('branch_id') ? (string) $formState->old('branch_id') === (string) ('') : (false))>Sin sucursal</option>@foreach($branches as $branch)<option value="{{ $branch->id }}"  @selected($formState->hasOld('branch_id') ? (string) $formState->old('branch_id') === (string) (($branch->id)) : ($formState->old('branch_id', $link->branch_id) == $branch->id))>{{ $branch->organization->name }} · {{ $branch->name }}</option>@endforeach</select>@fieldError('branch_id')<small>La sucursal debe pertenecer a la organización seleccionada.</small></div>
        <div><label for="code">Código{{ $link->exists ? ' *' : ' (opcional)' }}</label><input id="code" name="code" value="{{ $formState->old('code', $link->code) }}" @if($link->exists) required @endif @fieldAttributes('code', true)>@fieldError('code')<p><button type="button" class="copy-button" id="generate-code">Generar siguiente código</button> <small>Si queda vacío, se genera al guardar.</small></p></div>
        <div><label for="name">Nombre *</label><input id="name" name="name" value="{{ $formState->old('name', $link->name) }}" required @fieldAttributes('name', true)>@fieldError('name')</div>
        <div><label for="destination_type">Tipo de destino *</label><select id="destination_type" name="destination_type" required @fieldAttributes('destination_type', true)><option value="redirect"  @selected($formState->hasOld('destination_type') ? (string) $formState->old('destination_type') === (string) ('redirect') : ($formState->old('destination_type', $link->destination_type ?? 'redirect') === 'redirect'))>redirect</option></select>@fieldError('destination_type')</div>
        <div><x-admin.switch :required="true" :form-state="$formState" name="is_active" label="Estado" :checked="$formState->old('is_active', $link->is_active ?? true)" id="is_active" on="Activo" off="Inactivo" /></div>
    </div>
    <label for="destination_url">URL de destino *</label><input id="destination_url" name="destination_url" type="url" value="{{ $formState->old('destination_url', $link->destination_url) }}" required @fieldAttributes('destination_url', true)>@fieldError('destination_url')
    <div class="actions form-actions"><button type="submit">Guardar</button><x-admin.button variant="secondary" :href="route('admin.smart-links.index')">Cancelar</x-admin.button></div>
</form>@endcan
<script>
document.getElementById('generate-code').addEventListener('click', async () => {
    const response = await fetch(@json(route('admin.smart-links.next-code')));
    if (!response.ok) { alert('No se pudo generar el código.'); return; }
    document.getElementById('code').value = (await response.json()).code;
});
</script>
@endsection
