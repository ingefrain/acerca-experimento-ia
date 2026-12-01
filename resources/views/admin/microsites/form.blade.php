@extends('layouts.admin')
@section('title', $microsite->kind === 'product' ? ($microsite->exists ? 'Editar ficha de producto' : 'Nueva ficha de producto') : ($microsite->exists ? 'Editar micrositio' : 'Nuevo micrositio'))
@section('subtitle', 'Identidad y presentación pública')
@section('content')
@include('admin.microsites.editor-assets')
@include('admin.agenda.errors')
@can('operate')<form class="card" @unless($microsite->exists) data-suggest-slug @endunless method="POST" enctype="multipart/form-data" action="{{ $microsite->exists ? route('admin.microsites.update', $microsite) : route('admin.microsites.store') }}">
@formStart(hash('sha256', ($microsite->exists ? route('admin.microsites.update', $microsite) : route('admin.microsites.store')).'|resources/views/admin/microsites/form.blade.php:0'))
<p class="form-required-note">* Campos obligatorios. Los demás son opcionales.</p>

    @csrf @if($microsite->exists) @method('PUT') @endif
    <label for="kind">Tipo de página</label><select id="kind" name="kind" @fieldAttributes('kind', true)>
        <option value="standard" @selected($formState->old('kind', $microsite->kind ?? 'standard') === 'standard')>Micrositio</option>
        <option value="product" @selected($formState->old('kind', $microsite->kind) === 'product')>Ficha de producto</option>
    </select>@fieldError('kind')
    <details @if($formState->old('kind', $microsite->kind) === 'product') open @endif>
        <summary>Contenido de ficha de producto</summary>
        <p class="muted">Estos datos se muestran únicamente en las fichas de producto.</p>
        <div class="grid">
        @foreach(['creator_name'=>'Autor o fabricante', 'materials'=>'Técnica o materiales', 'dimensions'=>'Dimensiones'] as $field=>$label)
            <div><label for="{{ $field }}">{{ $label }}</label><input id="{{ $field }}" name="{{ $field }}" value="{{ $formState->old($field, $microsite->$field) }}" @fieldAttributes($field, true)>@fieldError($field)</div>
        @endforeach
        </div>
        <label for="additional_information">Información adicional</label><textarea id="additional_information" name="additional_information" maxlength="5000" @fieldAttributes('additional_information', true)>{{ $formState->old('additional_information', $microsite->additional_information) }}</textarea>@fieldError('additional_information')
        <div class="grid">
        @foreach($microsite->photos ?? [] as $index=>$path)
            <div><img class="upload-preview" src="{{ asset('storage/'.$path) }}" alt="Fotografía {{ $index + 1 }}">
            <label><input type="checkbox" name="remove_photos[]" value="{{ $index }}"> Quitar fotografía {{ $index + 1 }} al guardar</label></div>
        @endforeach
        </div>
        <label for="photos">Fotografía de la ficha</label><input id="photos" type="file" name="photos[]" accept="image/jpeg,image/png,image/webp">
        <p class="muted">Una fotografía, JPG, PNG o WebP, máximo 10 MB. Se convierte a WebP optimizado. Al subir otra, se reemplaza la anterior.</p>@fieldError('photos')
    </details>
    <h2>Información general</h2><p class="muted">Define el negocio, su URL y los colores de marca.</p>
    <div class="grid">
        <div><label for="organization_id">Organización *</label><select id="organization_id" name="organization_id" required @fieldAttributes('organization_id', true)><option value="" @selected($formState->hasOld('organization_id') ? (string) $formState->old('organization_id') === (string) ('') : (false))>Selecciona una organización</option>@foreach($organizations as $organization)<option value="{{ $organization->id }}"  @selected($formState->hasOld('organization_id') ? (string) $formState->old('organization_id') === (string) (($organization->id)) : ($formState->old('organization_id', $microsite->organization_id) == $organization->id))>{{ $organization->name }}</option>@endforeach</select>@fieldError('organization_id')</div>
        <div><label for="branch_id">Sucursal opcional</label><select id="branch_id" name="branch_id" @fieldAttributes('branch_id', true)><option value="" @selected($formState->hasOld('branch_id') ? (string) $formState->old('branch_id') === (string) ('') : (false))>Sin sucursal</option>@foreach($branches as $branch)<option value="{{ $branch->id }}"  @selected($formState->hasOld('branch_id') ? (string) $formState->old('branch_id') === (string) (($branch->id)) : ($formState->old('branch_id', $microsite->branch_id) == $branch->id))>{{ $branch->organization->name }} · {{ $branch->name }}</option>@endforeach</select>@fieldError('branch_id')</div>
        <div><label for="slug">Slug *</label><input id="slug" name="slug" data-slug-target value="{{ $formState->old('slug', $microsite->slug) }}" required @fieldAttributes('slug', true)>@fieldError('slug')</div>
        <div><label for="title">Título *</label><input id="title" name="title" data-slug-source value="{{ $formState->old('title', $microsite->title) }}" required @fieldAttributes('title', true)>@fieldError('title')</div>
        @include('admin.microsites.color-field', ['name'=>'primary_color', 'label'=>'Color principal', 'hint'=>'Da identidad al encabezado.', 'fallback'=>'#7A3CFF', 'value'=>$formState->old('primary_color', $microsite->primary_color)])
        @include('admin.microsites.color-field', ['name'=>'secondary_color', 'label'=>'Color secundario', 'hint'=>'Complementa el color principal.', 'fallback'=>'#00B4FF', 'value'=>$formState->old('secondary_color', $microsite->secondary_color)])
        <div><x-admin.switch :required="true" :form-state="$formState" name="is_active" label="Estado" :checked="$formState->old('is_active', $microsite->is_active ?? true)" id="is_active" on="Activo" off="Inactivo" /></div>
    </div>
    <div class="brand-sample" aria-label="Vista previa de colores"><span data-brand-color="primary_color">Principal</span><span data-brand-color="secondary_color">Secundario</span><p>Referencia de colores · las imágenes conservan sus propios colores.</p></div>
    <label for="description">Descripción</label><textarea id="description" name="description" @fieldAttributes('description', true)>{{ $formState->old('description', $microsite->description) }}</textarea>@fieldError('description')
    <div class="section-heading"><h2>Imágenes de marca</h2><p>El logo y la portada son opcionales.</p></div>
    <div class="grid">
        @include('admin.microsites.image-field', ['name'=>'logo', 'label'=>'Logo', 'hint'=>'La imagen que identifica al negocio.', 'path'=>$microsite->logo_path])
        @include('admin.microsites.image-field', ['name'=>'cover', 'label'=>'Portada', 'hint'=>'La imagen horizontal del encabezado.', 'path'=>$microsite->cover_path])
    </div>
    <p class="muted">Las imágenes se optimizan automáticamente al guardarlas.</p>
    <div class="actions form-actions"><button type="submit">Guardar</button><x-admin.button variant="secondary" :href="route('admin.microsites.index')">Cancelar</x-admin.button></div>
</form>@endcan
@if($microsite->exists)<p>Los botones se administran desde <a href="{{ route('admin.microsites.show', $microsite) }}">el detalle del micrositio</a>.</p>@endif
@endsection
