<details class="loyalty-customer-state loyalty-customer-management"><summary>Administrar cliente</summary>
    <a class="btn {{ $stateCustomer->is_active ? 'loyalty-danger' : 'btn-secondary' }}" href="#loyalty-state-confirmation" data-state-open>{{ $stateCustomer->is_active ? 'Desactivar cliente' : 'Reactivar cliente' }}</a>
</details>
<dialog class="loyalty-celebration loyalty-operation-dialog" id="loyalty-state-confirmation" aria-labelledby="loyalty-state-title" aria-describedby="loyalty-state-description">
    <h2 id="loyalty-state-title">{{ $stateCustomer->is_active ? '¿Desactivar cliente?' : '¿Reactivar cliente?' }}</h2>
    <p id="loyalty-state-description">{{ $stateCustomer->is_active ? 'Su historial y recompensas se conservarán. No podrá registrar visitas ni canjear hasta reactivarlo.' : 'Se comprobará la capacidad disponible antes de reactivarlo.' }}</p>
    <form method="POST" action="{{ route('admin.loyalty.customers.state', ['organization_id' => $organization->id]) }}">
        @csrf
        <input type="hidden" name="customer_ids[]" value="{{ $stateCustomer->id }}">
        <input type="hidden" name="is_active" value="{{ $stateCustomer->is_active ? 0 : 1 }}">
        <input type="hidden" name="confirmed" value="1">
        <div class="loyalty-dialog-actions"><a class="btn btn-secondary" data-dialog-cancel href="{{ route('admin.loyalty.customers.show', [$stateCustomer, 'organization_id' => $organization->id]) }}">Cancelar</a><button type="submit" class="{{ $stateCustomer->is_active ? 'loyalty-danger' : '' }}">{{ $stateCustomer->is_active ? 'Desactivar' : 'Reactivar' }}</button></div>
    </form>
</dialog>
