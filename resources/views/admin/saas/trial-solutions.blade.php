<ul class="solution-list">
@foreach($rows as $row)
    <li>{{ $row->solution_name_snapshot ?? $row->commercialSolution->name }}
    @foreach((array) $row->limits as $metric => $value)
        @php($definition = \App\Services\CommercialSolutionMetrics::forSolution($row->commercialSolution->slug)[$metric] ?? null)
        @php($label = match ($metric) { 'active_customers' => 'Consumidores activos', 'menu_views_monthly' => 'Visualizaciones mensuales', 'staff_count' => 'Profesionales activos', default => $definition['label'] ?? $metric })
        @if($definition) · {{ $label }}: {{ $value === null ? 'Sin límite contractual' : number_format($value) }} @endif
    @endforeach
    @if($row->commercialSolution->slug === 'menu')<small> · Medición y límites de visualizaciones todavía pendientes.</small>@endif
    @if($row->commercialSolution->slug === 'reviews')<small> · Sólo funcionalidad digital, sin dispositivos físicos.</small>@endif
    </li>
@endforeach
</ul>
