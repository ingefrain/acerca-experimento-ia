<section class="card financial-summary financial-summary-{{ $financial['state'] }}" aria-labelledby="financial-summary-title">
    <div class="financial-summary-heading">
        <span class="financial-summary-icon" aria-hidden="true"><x-admin.icon name="wallet" /></span>
        <div>
            <p class="eyebrow">Resumen de pagos</p>
            <h2 id="financial-summary-title">Estado financiero</h2>
            <strong class="financial-state">{{ $financial['status_label'] }}</strong>
            <p>{{ $financial['message'] }}</p>
        </div>
    </div>
    <dl class="financial-metrics">
        <div>
            <dt>Saldo pendiente</dt>
            <dd>{{ $financial['balance']['formatted'] }}</dd>
        </div>
        <div>
            <dt>Cargos pendientes</dt>
            <dd>{{ $financial['balance']['pending_count'] }} {{ $financial['balance']['pending_count'] === 1 ? 'cargo pendiente' : 'cargos pendientes' }}</dd>
        </div>
        <div>
            <dt>{{ $financial['contract_date_label'] }}</dt>
            <dd>{{ $financial['contract_date'] ?? 'Sin fecha programada' }}</dd>
        </div>
        @if($financial['paid_through'])<div><dt>Cobertura pagada hasta</dt><dd>{{ $financial['paid_through'] }}</dd></div>@endif
        @if($financial['next_due'])<div>
            <dt>{{ $financial['next_due_label'] }} del cargo</dt>
            <dd>@if($financial['next_due'])<time datetime="{{ $financial['next_due_iso'] }}">{{ $financial['next_due'] }}</time>@else—@endif</dd>
        </div>
        @endif
    </dl>
    @if($financial['charges'])
        <ul class="financial-charge-list" aria-label="Cargos pendientes más relevantes">
            @foreach($financial['charges'] as $charge)
                <li class="financial-charge-item">
                    <div>
                        <h3>{{ $charge['concept'] }}</h3>
                        <p>{{ $charge['kind_label'] }} · {{ $charge['status_label'] }}</p>
                    </div>
                    <div class="financial-charge-amount">
                        <strong>{{ $charge['balance'] }}</strong>
                        <span>Vence <time datetime="{{ $charge['due_iso'] }}">{{ $charge['due'] }}</time></span>
                    </div>
                </li>
            @endforeach
        </ul>
    @endif
    @if($financial['action_charge_id'])
        @php($financialActionUrl = route('admin.subscription', $financial['action_page'] > 1 ? ['charges_page' => $financial['action_page']] : []).'#charge-'.$financial['action_charge_id'])
        <div class="financial-summary-action">
            @if($financial['checkout_available'] && ! $financial['action_charge_in_preview'])
                <p>Pago disponible para <strong>{{ $financial['action_charge_concept'] }}</strong>.</p>
            @elseif(! $financial['checkout_available'])
                <p>Consulta el detalle de tus cargos y opciones de pago.</p>
            @endif
            <a class="btn {{ $financial['checkout_available'] ? '' : 'btn-secondary' }}" href="{{ $financialActionUrl }}">
                {{ $financial['checkout_available'] ? 'Pagar ahora' : 'Ver cargos pendientes' }}
            </a>
        </div>
    @endif
</section>