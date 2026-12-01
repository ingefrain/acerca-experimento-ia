<form method="POST" action="{{ $solution->exists ? route('admin.commercial-solutions.update', $solution) : route('admin.commercial-solutions.store') }}">
@formStart('solution-'.($solution->id ?? 'new'))
@csrf
@if($solution->exists) @method('PUT') @endif
<p class="form-required-note">* Campos obligatorios. Los demás son opcionales.</p>
<div class="grid">
    <label>Nombre *<input name="name" required maxlength="255" value="{{ $formState->old('name', $solution->name) }}" @fieldAttributes('name', false)>@fieldError('name')</label>
    @if($solution->exists)
    <label>Clave interna<input name="slug" readonly value="{{ $solution->slug }}" @fieldAttributes('slug', false)>@fieldError('slug')<small class="muted">Conecta esta solución con las funciones del sistema. No podrá cambiarse después de crearla.</small></label>
    @else
    <label>Función del sistema *<select name="capability" required @fieldAttributes('capability', false)>
        <option value="">Selecciona una función</option>
        @foreach(\App\Services\CommercialCapabilities::CATALOG as $key => $capability)@continue($key === 'leads')<option value="{{ $key }}" @selected($formState->old('capability') === $key)>{{ $capability['name'] }}</option>@endforeach
        <option value="custom" @selected($formState->old('capability') === 'custom')>Personalizada · avanzada</option>
    </select>@fieldError('capability')<small class="muted">La función seleccionada determina la clave interna automáticamente.</small></label>
    <details @if($formState->old('capability') === 'custom') open @endif><summary>Clave personalizada · avanzada</summary>
        <label>Clave interna<input name="slug" maxlength="100" pattern="[a-z][a-z0-9-]*" value="{{ $formState->old('slug') }}" @fieldAttributes('slug', false)>@fieldError('slug')</label>
        <p class="muted">Sólo se usa con la función Personalizada. Escribir una clave no crea funciones del sistema. No podrá cambiarse después de crearla.</p>
    </details>
    @endif
    <label>Capa *<select name="commercial_layer" required @fieldAttributes('commercial_layer', false)>@foreach(\App\Models\CommercialSolution::LAYERS as $value => $label)<option value="{{ $value }}" @selected($formState->old('commercial_layer', $solution->commercial_layer ?? 'conversion') === $value)>{{ $label }}</option>@endforeach</select>@fieldError('commercial_layer')</label>
</div>
<label>Descripción<textarea name="description" maxlength="5000" rows="2" @fieldAttributes('description', false)>{{ $formState->old('description', $solution->description) }}</textarea>@fieldError('description')</label>
<input type="hidden" name="is_active" value="0">
<label class="check"><input type="checkbox" name="is_active" value="1" @checked($formState->old('is_active', $solution->exists ? $solution->is_active : true)) @fieldAttributes('is_active', false)> Activa para nuevas ofertas</label>@fieldError('is_active')
<p class="muted">Desactivar una solución conserva los contratos y las ofertas existentes.</p>
<button type="submit">{{ $solution->exists ? 'Guardar solución' : 'Crear solución' }}</button>
</form>
