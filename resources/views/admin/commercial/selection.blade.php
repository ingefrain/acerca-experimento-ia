@fieldError('solutions')
@forelse($solutions as $solution)
@php
    $included = $selected->firstWhere('commercial_solution_id', $solution->id);
    $limits = (array) ($included?->limits ?? []);
    $prefix = 'solutions['.$solution->id.']';
@endphp
<fieldset class="commercial-choice">
    <legend>{{ $solution->name }}{{ $solution->is_active ? '' : ' · Inactiva' }}</legend>
    <input type="hidden" name="{{ $prefix }}[included]" value="0">
    <label class="check"><input type="checkbox" name="{{ $prefix }}[included]" value="1" @checked($formState->old($prefix.'[included]', (bool) $included)) @fieldAttributes($prefix.'[included]', false)> Incluida</label>
    @foreach(\App\Services\CommercialSolutionMetrics::forSolution($solution->slug) as $key => $metric)
    @php
        $metricPrefix = $prefix.'[metrics]['.$key.']';
        $mode = array_key_exists($key, $limits) ? ($limits[$key] === null ? 'unlimited' : 'value') : 'undefined';
    @endphp
    <div class="commercial-metric">
        <label>{{ $metric['label'] }}<select name="{{ $metricPrefix }}[mode]" @fieldAttributes($metricPrefix.'[mode]', false)>
            @foreach(['undefined' => 'No definido', 'value' => 'Límite contractual', 'unlimited' => 'Sin límite'] as $value => $label)
            @continue($solution->slug === 'product-sheets' && $value === 'unlimited')
            <option value="{{ $value }}" @selected($formState->old($metricPrefix.'[mode]', $mode) === $value)>{{ $label }}</option>
            @endforeach
        </select>@fieldError($metricPrefix.'[mode]')</label>
        <label>Valor del límite<input type="number" min="1" step="1" inputmode="numeric" name="{{ $metricPrefix }}[value]" value="{{ $formState->old($metricPrefix.'[value]', $limits[$key] ?? '') }}" @fieldAttributes($metricPrefix.'[value]', false)>@fieldError($metricPrefix.'[value]')</label>
    </div>
    @endforeach
</fieldset>
@empty
<p>No hay soluciones. <a href="{{ route('admin.commercial-solutions.index') }}">Crear una solución</a>.</p>
@endforelse
<p class="muted">Selecciona Incluida para incorporar la solución. No definido conserva la métrica sin condición explícita. Sin límite es una condición expresa. El valor sólo se usa al seleccionar Límite contractual.</p>
