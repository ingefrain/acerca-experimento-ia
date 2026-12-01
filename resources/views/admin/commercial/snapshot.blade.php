@forelse($rows as $row)
@php
    $values = (array) $row['limits'];
    $slug = \App\Models\CommercialSolution::find($row['commercial_solution_id'])?->slug;
    $metrics = \App\Services\CommercialSolutionMetrics::forSolution($slug ?? '');
@endphp
<div class="commercial-summary">
    <h3>{{ $row['solution_name_snapshot'] }}</h3>
    @if($values === [])<p>Incluida sin límites explícitos.</p>@endif
    @foreach($values as $key => $value)
    <p>{{ $metrics[$key]['label'] ?? $key }}: <strong>{{ $value === null ? 'Sin límite' : number_format($value) }}</strong></p>
    @endforeach
</div>
@empty
<p>No se registraron soluciones en estas condiciones.</p>
@endforelse
