@props(['action' => null, 'expanded' => true, 'filterKeys' => null])
@php($hasFilters = ($filterKeys === null ? collect(request()->query())->except('page') : collect(request()->query())->only($filterKeys))->filter(fn ($value) => filled($value))->isNotEmpty())
<details class="filter-panel card" @if($expanded) open @endif data-filter-panel data-filter-active="{{ $hasFilters ? 'true' : 'false' }}">
    <summary><span><x-admin.icon name="filter" :size="18" /> Filtros @if($hasFilters)<span class="badge badge-soon">Aplicados</span>@endif</span><span class="filter-hint">Mostrar / ocultar</span><x-admin.icon name="chevron" :size="16" /></summary>
    <form method="GET" @if($action) action="{{ $action }}" @endif {{ $attributes->class(['filter-grid']) }}>
        {{ $slot }}
    </form>
</details>
