<div class="requests-grid">
@forelse($pending as $item)
@include('admin.loyalty.binding-card')
@empty<div class="card">No hay vinculaciones pendientes.</div>@endforelse
</div><div class="pagination">{{ $pending->links('admin.partials.pagination') }}</div>
<h2>Últimas resoluciones</h2><div class="requests-grid">@foreach($history as $item)<article class="card request-card"><h3>{{ $item->proposed_name ?? 'Datos temporales depurados' }}</h3><p>{{ ['consumed'=>'Vinculación completada','rejected'=>'Rechazada','expired'=>'Vencida'][$item->status] ?? $item->status }} · Solicitud #{{ $item->id }}</p><p>{{ $item->resolver?->name ?? 'Sistema' }} · {{ $item->resolved_at?->timezone(config('acerca.timezone'))->format('d/m H:i') }}</p></article>@endforeach</div>
