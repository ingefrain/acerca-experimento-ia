@extends('layouts.admin')
@section('title', 'Configurar Fidelización')
@section('subtitle', 'Un programa para tu negocio')
@section('styles')<link rel="stylesheet" href="{{ asset('assets/admin/loyalty.css') }}">@endsection
@section('content')
<div class="page-intro"><div><h2>Cada visita cuenta.</h2><p>Define tu programa y las recompensas para tus clientes.</p></div>@include('admin.loyalty.navigation')</div>

<section class="card" aria-labelledby="portal-setup-title">
    <h2 id="portal-setup-title">Portal de autoservicio</h2>
    @php
        $pendingPortal = collect($portalRequirements)->where('done', false);
    @endphp
    <x-admin.alert variant="info">@if($pendingPortal->isNotEmpty())Siguiente paso: {{ $pendingPortal->first()['label'] }}.@elseif(!$selfServicePortal?->is_enabled)El portal se habilita automáticamente al ingresar aquí con Fidelización activa.@elseTu portal está funcionando. Puedes compartirlo desde Mostrar QR.@endif</x-admin.alert>
    <ul>@foreach($portalRequirements as $requirement)<li>{{ $requirement['done'] ? 'Completado' : 'Pendiente' }}: {{ $requirement['label'] }}</li>@endforeach</ul>
    <div class="actions">
        <a class="btn btn-secondary" href="{{ route('admin.organization-privacy.index', $organization) }}">Crear o revisar aviso de privacidad</a>
        @if($selfServicePortal?->is_enabled && $pendingPortal->isEmpty())<a class="btn" href="{{ route('admin.loyalty.qr.show', ['organization_id' => $organization->id]) }}">Mostrar QR</a>@endif
    </div>
</section>
@php
    $colors = ['#7C3AED' => 'Violeta', '#0284C7' => 'Azul', '#059669' => 'Verde', '#EA580C' => 'Naranja', '#DB2777' => 'Rosa'];
    $color = old('primary_color', $program->primary_color);
    $color = (is_string($color) && preg_match('/\A#[0-9a-fA-F]{6}\z/', $color)) ? $color : '#7A3CFF';
    $rows = old('milestones', $program->exists ? $program->milestones->map(fn ($item) => ['position' => $item->position, 'description' => $item->description])->all() : []);
    $rows = is_array($rows) ? array_values(array_filter($rows, 'is_array')) : [];
@endphp
<div class="loyalty-configuration">
    <form class="card" id="loyalty-program-form" method="POST" action="{{ route('admin.loyalty.configuration.save', ['organization_id' => $organization->id]) }}" data-locked="false">
        @formStart('loyalty-program')
        @csrf @method('PUT')
        <input type="hidden" name="organization_id" value="{{ $organization->id }}">
        <label for="program_name">Nombre del programa *</label>
        <input id="program_name" name="name" maxlength="100" required value="{{ $formState->old('name', $program->name) }}" @fieldAttributes('name', true)>@fieldError('name')

        <label for="visits_required">Visitas por tarjeta *</label>
        <input id="visits_required" name="visits_required" type="number" min="1" max="100" required value="{{ $formState->old('visits_required', $program->visits_required) }}" @fieldAttributes('visits_required', true)>@fieldError('visits_required')
        <small>Entre 1 y 100 visitas.</small>
        <p class="loyalty-eyebrow">Esquema vigente {{ $program->scheme_version }}</p>
        @if($locked)<x-admin.alert variant="info">Al guardar cambios crearás un nuevo esquema. Los ciclos en curso conservan sus condiciones; las nuevas tarjetas y los nuevos ciclos usarán el esquema nuevo.</x-admin.alert>@endif
        <div class="loyalty-rewards-heading"><h2>Recompensas</h2><button type="button" class="btn btn-secondary" id="loyalty-add-reward">Agregar recompensa</button></div>
        <p class="muted">Elige la visita y lo que recibirá el cliente al alcanzarla.</p>
        <div id="loyalty-reward-fields">
            @foreach($rows as $index => $row)
            <div class="loyalty-reward-row">
                <div><label for="reward_position_{{ $index }}">Visita *</label><input id="reward_position_{{ $index }}" type="number" name="milestones[{{ $index }}][position]" min="1" max="100" required value="{{ is_scalar($row['position'] ?? null) ? $row['position'] : '' }}" @fieldAttributes('milestones['.$index.'][position]', true)>@fieldError('milestones['.$index.'][position]')</div>
                <div><label for="reward_description_{{ $index }}">Recompensa *</label><input id="reward_description_{{ $index }}" name="milestones[{{ $index }}][description]" maxlength="500" required value="{{ is_scalar($row['description'] ?? null) ? $row['description'] : '' }}" @fieldAttributes('milestones['.$index.'][description]', true)>@fieldError('milestones['.$index.'][description]')</div>
                <button type="button" class="btn btn-secondary" data-remove-reward aria-label="Quitar recompensa">Quitar</button>
            </div>
            @endforeach
        </div>
        @fieldError('milestones')
        <section class="loyalty-action-group" aria-labelledby="program-actions-title"><h2 id="program-actions-title">Configuración del programa</h2>
        <div class="actions form-actions"><button type="submit">{{ $locked ? 'Crear nuevo esquema' : 'Guardar programa' }}</button><a class="btn btn-secondary" href="{{ route('admin.loyalty.index', ['organization_id' => $organization->id]) }}">Volver a clientes</a></div></section>
        <section class="loyalty-action-group" aria-labelledby="capacity-actions-title"><h2 id="capacity-actions-title">Capacidad contratada</h2>
        <div class="actions"><a class="btn btn-secondary" href="{{ route('admin.loyalty.capacity', ['organization_id' => $organization->id]) }}">Mejorar plan</a><a class="btn btn-secondary" href="{{ route('admin.loyalty.cleanup', ['organization_id' => $organization->id]) }}">Liberar capacidad</a></div></section>
        <noscript><p class="muted">Activa JavaScript para agregar recompensas y actualizar la vista previa.</p></noscript>
    </form>
    <aside class="loyalty-preview-wrapper" aria-label="Vista previa de la tarjeta">
        <div class="loyalty-preview" id="loyalty-preview" style="--loyalty-color: {{ $color }}; --loyalty-surface: #faf9fd">
            <p class="loyalty-eyebrow">Tarjeta de fidelización</p>
            <h2 id="loyalty-preview-name">{{ $program->name }}</h2>
            <p class="muted">{{ $organization->name }}</p>
            <div class="loyalty-preview-meta"><strong>Tus visitas</strong><span id="loyalty-preview-count">0 / {{ $program->visits_required }}</span></div>
            <div class="loyalty-circles" id="loyalty-preview-circles"></div>
            <ul class="loyalty-preview-rewards" id="loyalty-preview-rewards"></ul>
        </div>
        <p class="muted loyalty-preview-caption">Vista previa · los círculos con estrella tienen recompensa</p>
    </aside>
</div>
@if($program->exists)
<form class="card" method="POST" enctype="multipart/form-data" action="{{ route('admin.loyalty.configuration.logo', ['organization_id' => $organization->id]) }}">
    @csrf @method('PUT')
    <h2>Logo en la tarjeta pública</h2>
    <p class="muted">Se muestra en las tarjetas de este establecimiento, sin cambiar sus visitas ni recompensas.</p>
    @if($program->logoUrl())<img class="loyalty-program-logo" src="{{ $program->logoUrl() }}" alt="Logo de {{ $organization->name }}">@endif
    <label for="loyalty-logo" class="loyalty-logo-dropzone" data-logo-dropzone>
        <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M12 16V3m-5 5 5-5 5 5M4 16v5h16v-5"/></svg>
        <strong>Arrastra tu logo aquí o selecciona una imagen</strong>
        <small id="loyalty-logo-help">JPEG, PNG o WebP · máximo 10 MB. Se guardará como WebP.</small>
        <input id="loyalty-logo" type="file" name="logo" accept="image/jpeg,image/png,image/webp" aria-describedby="loyalty-logo-help loyalty-logo-selection">
    </label>
    <p id="loyalty-logo-selection" class="muted" role="status" data-logo-selection>Sin imagen seleccionada.</p>
    @error('logo')<p role="alert">{{ $message }}</p>@enderror
    @if($program->logoUrl())<label><input type="checkbox" name="remove_logo" value="1"> Quitar logo actual</label>@endif
    <div class="actions"><button type="submit">Guardar logo</button></div>
</form>
@else
<p class="muted">Guarda el programa para agregar su logo.</p>
@endif
<section class="card loyalty-color-settings" data-color-settings><h2>Colores de la tarjeta</h2>
        <fieldset class="loyalty-color-field"><legend>Color de la tarjeta</legend><div class="loyalty-colors">
            @foreach($colors as $value => $label)
            <label class="loyalty-color" style="--swatch: {{ $value }}"><input form="loyalty-program-form" type="radio" name="color_preset" value="{{ $value }}" @checked($color === $value)><span style="background: {{ $value }}" aria-hidden="true"></span>{{ $label }}</label>
            @endforeach
        </div>
        <label for="custom-card-color">Color personalizado</label>
        <div class="loyalty-custom-color"><input form="loyalty-program-form" type="color" data-color-picker value="{{ $color }}" aria-label="Elegir color personalizado"><input form="loyalty-program-form" id="custom-card-color" name="primary_color" value="{{ $color }}" pattern="#[0-9a-fA-F]{6}" maxlength="7" spellcheck="false" aria-describedby="custom-color-help"></div>
        <small id="custom-color-help">Déjalo vacío para usar ACERCA: violeta con fondo neutro.</small>
        </fieldset>
        @fieldError('primary_color')
<button type="button" class="btn btn-secondary" data-default-colors>Usar colores ACERCA</button>
<button type="submit" form="loyalty-program-form" class="btn">Guardar configuración</button>
<p class="muted">También guarda los cambios del programa. Los ciclos existentes conservan su esquema.</p>
</section>
<template id="loyalty-reward-template">
    <div class="loyalty-reward-row">
        <div><label>Visita *</label><input type="number" min="1" max="100" required data-position></div>
        <div><label>Recompensa *</label><input maxlength="500" required data-description placeholder="Ej. 50% de descuento"></div>
        <button type="button" class="btn btn-secondary" data-remove-reward aria-label="Quitar recompensa">Quitar</button>
    </div>
</template>
@endsection
@push('scripts')<script src="{{ asset('assets/admin/loyalty.js') }}" defer></script>@endpush
