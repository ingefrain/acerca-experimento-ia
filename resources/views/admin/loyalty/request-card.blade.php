<article class="card request-card binding-admin-card">
            <div class="request-card-heading"><h3>{{ $item->customer->name }}</h3><span class="request-state request-state-pending">Pendiente</span></div>
            <p class="muted">Solicitud #{{ $item->id }}</p>
            <dl class="request-details">
                <div><dt>Solicitada</dt><dd>{{ $item->created_at->timezone($zone)->format('d/m/Y H:i:s') }}</dd></div>
                <div><dt>Vence</dt><dd>{{ $item->expires_at->timezone($zone)->format('d/m/Y H:i:s') }}</dd></div>
            </dl>
            @can('create', \App\Models\LoyaltyVisit::class)
            <div class="request-actions">
                <form data-binding-form method="POST" action="{{ route('admin.loyalty.requests.approve', ['id' => $item->id] + $context) }}">@csrf<button type="submit">Aprobar</button></form>
                <details class="request-rejection">
                    <summary class="btn btn-secondary">Rechazar</summary>
                    <form data-binding-form method="POST" action="{{ route('admin.loyalty.requests.reject', ['id' => $item->id] + $context) }}">
                        @csrf
                        <p>No se acreditará ninguna visita.</p>
                        <label class="request-check"><input type="checkbox" name="confirm_reject" value="1" required> Confirmo el rechazo.</label>
                        <button type="submit" class="btn btn-secondary">Confirmar rechazo</button>
                    </form>
                </details>
            </div>
            @endcan
        </article>
