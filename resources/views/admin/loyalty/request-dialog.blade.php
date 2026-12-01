@once
<link rel="stylesheet" href="{{ asset('assets/admin/loyalty-requests.css') }}">
<link rel="stylesheet" href="{{ asset('assets/loyalty-binding.css') }}?v={{ filemtime(public_path('assets/loyalty-binding.css')) }}">
<dialog data-request-dialog class="loyalty-request-dialog" aria-labelledby="request-dialog-title"
    data-visits-url="{{ route('admin.loyalty.requests.index', ['organization_id' => $organization->id]) }}"
    @can('create', \App\Models\LoyaltyCustomer::class) data-bindings-url="{{ route('admin.loyalty.bindings.index', ['organization_id' => $organization->id]) }}" @endcan>
    <header><h2 id="request-dialog-title">Nueva solicitud</h2><button class="btn btn-secondary" type="button" data-request-close>Cerrar</button></header>
    <p data-request-message role="status"></p>
    <div data-request-content></div>
    <button class="btn" type="button" data-request-next hidden>Ver siguiente solicitud</button>
</dialog>
@push('scripts')
<script src="{{ asset('assets/loyalty-binding.js') }}?v={{ filemtime(public_path('assets/loyalty-binding.js')) }}" defer></script>
<script src="{{ asset('assets/admin/loyalty-request-dialog.js') }}?v={{ filemtime(public_path('assets/admin/loyalty-request-dialog.js')) }}" defer></script>
@endpush
@endonce
