<section class="card loyalty-capacity-summary" aria-label="Capacidad de Fidelización">
    <h2>{{ $capacity['tier'] ? 'Fidelización '.app(\App\Services\LoyaltyCommercial::class)->levels()[$capacity['tier']]['name'] : 'Capacidad pendiente de definir' }}</h2>
    <div class="loyalty-capacity-visual"><div class="loyalty-capacity-donut" style="--usage-angle: {{ min(100, max(0, $capacity['percent'] ?? 0)) * 3.6 }}deg" role="img" aria-label="Uso de capacidad: {{ $capacity['percent'] === null ? 'Sin porcentaje definido' : $capacity['percent'].' por ciento utilizado' }}"><strong>{{ $capacity['percent'] === null ? '—' : $capacity['percent'].'%' }}</strong></div>
    <div class="loyalty-capacity-facts">
        <p><strong>{{ $capacity['active'] }}</strong><span>Clientes activos</span></p>
        <p><strong>{{ !$capacity['tier'] ? 'Sin definir' : ($capacity['capacity'] ?? 'Sin límite') }}</strong><span>Capacidad contratada</span></p>
        <p><strong>{{ !$capacity['tier'] ? '—' : ($capacity['available'] ?? 'Sin límite') }}</strong><span>Lugares disponibles</span></p>
        <p><strong>{{ $capacity['percent'] === null ? '—' : $capacity['percent'].'%' }}</strong><span>Utilizado</span></p>
    </div>
    </div>
    @if($capacity['percent'] !== null && $capacity['percent'] >= 80)<x-admin.alert variant="{{ $capacity['percent'] >= 100 ? 'error' : 'info' }}">{{ $capacity['percent'] >= 100 ? 'Capacidad completa (100%). Las operaciones de clientes activos continúan disponibles.' : ($capacity['percent'] >= 90 ? 'Has alcanzado el 90% de tu capacidad.' : 'Has alcanzado el 80% de tu capacidad.') }}</x-admin.alert>@endif
    @if(!request()->routeIs('admin.loyalty.index') || ($capacity['percent'] !== null && $capacity['percent'] >= 80))
    @can('update', $organization)<div class="actions"><a class="btn" href="{{ route('admin.loyalty.capacity', ['organization_id' => $organization->id]) }}">Mejorar plan</a><a class="btn btn-secondary" href="{{ route('admin.loyalty.cleanup', ['organization_id' => $organization->id]) }}">Liberar capacidad</a></div>@endcan
    @endif
</section>
