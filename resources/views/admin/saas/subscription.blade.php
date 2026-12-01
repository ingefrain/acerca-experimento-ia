@extends('layouts.admin')
@section('title', 'Mi plan')
@section('subtitle', 'Tu suscripción, cobertura y movimientos.')
@section('styles')
<link rel="stylesheet" href="{{ asset('assets/admin/subscription.css') }}?v={{ filemtime(public_path('assets/admin/subscription.css')) }}">
@endsection
@section('content')
<div class="subscription-portal">
@if($organization->is_permanent_demo)
<div class="card"><h2>Cuenta demo permanente</h2><p>Todos los servicios incluidos, sin vencimiento ni cargos nuevos. Hasta 2,000 fichas publicadas; las demás capacidades no tienen límite. No incluye dispositivos físicos.</p><p>Los datos y movimientos históricos se conservan.</p></div>
@else
    <details class="card"><summary>Consultar información histórica</summary>
        <p>Los datos se conservan cuando una solución deja de estar habilitada. Estos accesos permiten consultar, sin reactivar el servicio.</p>
        <div class="actions">
        @foreach(['appointments' => 'Agenda', 'loyalty' => 'Fidelización', 'microsites' => 'Micrositios y fichas', 'menus' => 'Menú digital', 'smart-links' => 'Smart Links y reseñas', 'leads' => 'Leads'] as $module => $label)
            @if(app(\App\Services\ContractedModules::class)->canReadHistory(auth()->user(), $module))<a class="btn btn-secondary" href="{{ route('admin.'.$module.'.index') }}">{{ $label }}</a>@endif
        @endforeach
        </div>
    </details>
    @if($organization->subscriptions()->whereHas('solutions.commercialSolution', fn($query) => $query->where('slug', 'product-sheets'))->exists())
        @include('admin.microsites.photo-retention')
    @endif
    @if($freeTrial ?? null)
    @include('admin.saas.trial-evaluation', ['evaluation' => $freeTrial, 'canChange' => $trialCanSelect,
        'evaluationAction' => route('admin.trial.offer'), 'evaluationOffers' => $evaluationChoices])
    <section class="card" aria-labelledby="trial-plan-title">
        <h2 id="trial-plan-title">Plan que deseas contratar después</h2>
        <p>{{ $freeTrial->trial_offer_plan_id ? 'Tu oferta en evaluación conserva su cobertura hasta' : 'Acceso completo hasta' }} {{ $freeTrial->trial_ends_at->setTimezone(config('acerca.timezone'))->format('d/m/Y H:i') }}. Sin renovación ni cobro automático. Los dispositivos NFC físicos no están incluidos.</p>
        @if(!$freeTrial->trial_ends_at->isFuture() && !$trialSelection?->paid_through)
            <p role="status">Tu prueba terminó. Conservamos tus datos; elige un plan y paga para reactivar los servicios.</p>
        @endif
        @if($trialPaidStart)
            <p>Inicio {{ $trialPaidStart->setTimezone(config('acerca.timezone'))->format('d/m/Y H:i') }} · Renovación {{ $trialPaidRenewal->setTimezone(config('acerca.timezone'))->format('d/m/Y H:i') }}.
            @if(!$trialSelection?->paid_through && !$freeTrial->trial_ends_at->isFuture()) Las fechas definitivas se calcularán desde el pago confirmado. @endif</p>
        @endif
        @if($trialSelection)
            <h3>{{ $trialSelection->plan->name }} · ${{ number_format($trialSelection->amount, 2) }} MXN/mes</h3>
            @if($trialSelection->paid_through)
                <p role="status">Pago confirmado. La cobertura está reservada; el pago anticipado no reduce tu prueba.</p>
            @elseif($trialSelection->charges()->where('status', 'pending')->exists())
                <p role="status">Hay una orden pendiente con sus condiciones originales. Consulta su importe y opciones de pago en Cargos.</p>
            @elseif(!$trialReplaceable)
                <p role="status">Esta selección requiere revisión de pagos u operaciones del proveedor. No se emitirá otra orden mientras se resuelve.</p>
            @else
                <p role="status">Preferencia guardada sin deuda. No se generaron cargos ni checkout al seleccionarla.</p>
                @if($trialSelection->charges()->where('status', 'cancelled')->exists())
                    <p>La orden anterior está cancelada y se conserva en el historial. No se reabrirá.</p>
                @endif
            @endif
            @include('admin.saas.trial-solutions', ['rows' => $trialSelection->solutions])
        @endif
        @if($trialCanSelect && $trialSelection && $trialReplaceable && !$freeTrial->trial_ends_at->isFuture())
            <a class="btn primary" href="{{ route('admin.trial.order.review') }}">Revisar condiciones para contratar y pagar</a>
        @endif
        @if($trialSelection && !$trialReplaceable && !$trialSelection->paid_through)
            <p>Hay una orden o una operación de pago que debe revisarse en Cargos. Si requiere conciliación, no se emitirá otra orden.</p>
        @endif
        @if($trialCanSelect && (!$trialSelection || $trialReplaceable))
            <p>{{ $trialSelection ? 'Puedes cambiar tu preferencia sin generar cargos. Tu prueba conserva sus fechas y capacidades.' : 'Selecciona tu preferencia. No se generarán cargos ni checkout.' }}</p>
            @foreach($errors->get('plan_id') as $capacityError)<p class="field-error" role="alert">{{ $capacityError }}</p>@endforeach
            <div class="trial-plan-choices">
            @foreach($trialChoices as $choice)
                @continue($trialSelection?->plan_id === $choice->id)
                <article class="card">
                    <h3>{{ app(\App\Services\CommercialPlanPresentation::class)->label($choice) }}</h3>
                    @if($choice->solutions->contains(fn ($row) => $row->commercialSolution?->slug === 'reviews'))<p>Reseñas NFC incluye la funcionalidad digital; no incluye dispositivos físicos.</p>@endif
                    @if($choice->solutions->contains(fn ($row) => $row->commercialSolution?->slug === 'menu'))<p>En Menú digital, la medición y los límites de visualizaciones todavía están pendientes.</p>@endif
                    <form method="POST" action="{{ route('admin.trial.select') }}">@formStart('trial-plan-'.$choice->id) @csrf
                        <input type="hidden" name="plan_id" value="{{ $choice->id }}">
                        @if($trialSelection)
                            <input type="hidden" name="previous_selection_id" value="{{ $trialSelection->id }}">
                            <label>Motivo del cambio <input name="change_reason" required maxlength="500"></label>
                            <label><input type="checkbox" name="confirm_replacement" value="1" required> Confirmo cambiar mi preferencia. No se generan cargos y la prueba no cambia.</label>
                        @endif
                        <p><strong>Plan que desea contratar después</strong>. Guardar esta preferencia no genera cargos ni checkout.</p><button class="btn primary" type="submit">Seleccionar {{ $choice->name }}</button>
                    </form>
                </article>
            @endforeach
            </div>
        @endif
        @if($trialSelection?->paid_through && !$trialSelection->starts_at->isFuture())
            @php($agendaCapacity = app(\App\Services\AgendaStaffCapacity::class)->summary($organization))
            @php($loyaltyCapacity = app(\App\Services\LoyaltyCommercial::class)->profile($organization))
            @if($agendaCapacity['capacity'] !== null && $agendaCapacity['used'] > $agendaCapacity['capacity'])
                <p role="status">Agenda: {{ $agendaCapacity['used'] }} profesionales activos de {{ $agendaCapacity['capacity'] }} incluidos. Conservamos profesionales y reservas. No puedes habilitar más; regulariza voluntariamente o solicita mayor capacidad.</p>
            @endif
            @if($loyaltyCapacity['capacity'] !== null && $loyaltyCapacity['active'] > $loyaltyCapacity['capacity'])
                <p role="status">Fidelización: {{ $loyaltyCapacity['active'] }} consumidores activos de {{ $loyaltyCapacity['capacity'] }} incluidos. Conservamos su historial. No puedes dar de alta ni reactivar más; regulariza voluntariamente o mejora tu capacidad.</p>
            @endif
        @endif
    </section>
    @endif

    <section class="subscription-overview" aria-label="Resumen de tu plan">
        <article class="summary-card summary-state state-{{ $state['code'] }}">
            <span class="summary-icon" aria-hidden="true"><x-admin.icon name="check" /></span>
            <div class="summary-copy"><span class="summary-label">Estado del servicio</span><strong>{{ $state['label'] }}</strong><small>{{ $state['title'] }}</small></div>
        </article>
        <article class="summary-card summary-balance">
            <span class="summary-icon" aria-hidden="true"><x-admin.icon name="wallet" /></span>
            <div class="summary-copy"><span class="summary-label">Saldo pendiente</span><strong>{{ $balance['formatted'] }}</strong><small>{{ $balance['pending_count'] === 0 ? 'Sin cargos pendientes.' : ($balance['pending_count'] === 1 ? '1 cargo pendiente de pago.' : $balance['pending_count'].' cargos pendientes de pago.') }}</small></div>
        </article>
        <article class="summary-card">
            <span class="summary-icon" aria-hidden="true"><x-admin.icon name="building" /></span>
            <div class="summary-copy">
                <span class="summary-label">Plan actual</span>
                <strong>{{ $subscription['name'] ?? '—' }}</strong>
                <small>
                    @if($subscription)
                        {{ $subscription['interval'] }} · {{ $subscription['price'] }}
                    @else
                        Sin contrato vigente
                    @endif
                </small>
            </div>
        </article>
        <article class="summary-card">
            <span class="summary-icon" aria-hidden="true"><x-admin.icon name="calendar" /></span>
            <div class="summary-copy">
                <span class="summary-label">Próxima renovación</span>
                <strong>{{ $subscription['renews'] ?? '—' }}</strong>
                <small>
                    @if(($subscription['billing_mode'] ?? null) === 'manual')
                        Próxima fecha de renovación contractual.
                    @elseif($subscription)
                        Fecha prevista para el siguiente periodo.
                    @else
                        Sin fecha disponible.
                    @endif
                </small>
            </div>
        </article>
    </section>

    <section class="coverage-banner state-{{ $state['code'] }}" aria-labelledby="coverage-title">
        <div class="coverage-heading">
            <span class="coverage-icon" aria-hidden="true"><x-admin.icon name="check" :size="22" /></span>
            <div><span class="section-kicker">Estado contractual</span><h2 id="coverage-title">Cobertura</h2><p>{{ $state['message'] }}</p></div>
        </div>
        <dl class="coverage-facts">
            @forelse($state['facts'] as $label => $value)
                <div><dt>{{ $label }}</dt><dd>{{ $value }}</dd></div>
            @empty
                <div><dt>Disponibilidad</dt><dd>No hay fechas contractuales disponibles.</dd></div>
            @endforelse
        </dl>
    </section>

    <section class="plan-details card" aria-labelledby="plan-details-title">
        <div class="section-heading compact-heading">
            <span class="section-icon" aria-hidden="true"><x-admin.icon name="building" /></span>
            <div><span class="section-kicker">Tu contrato</span><h2 id="plan-details-title">Detalles de tu plan</h2></div>
        </div>
        @if($subscription)
            <dl class="plan-details-grid">
                <div><dt>Plan</dt><dd>{{ $subscription['name'] }}</dd></div>
                <div><dt>Periodicidad</dt><dd>{{ $subscription['interval'] }}</dd></div>
                <div><dt>Precio contractual</dt><dd>{{ $subscription['price'] }}</dd></div>
                <div><dt>Inicio del contrato</dt><dd>{{ $subscription['starts'] }}</dd></div>
                <div><dt>Cliente / empresa</dt><dd>{{ $organization->name }}</dd></div>
            </dl>
            @if($subscription['solutions'])
                <div class="contracted-solutions"><h3>Soluciones contratadas</h3><ul class="solution-list">@foreach($subscription['solutions'] as $solution)<li>{{ $solution }}</li>@endforeach</ul></div>
            @endif
        @else
            <p class="muted">No mostramos un plan ni fechas de cobertura cuando no existe un contrato vigente.</p>
        @endif
    </section>

    <section class="economic-section charges-section card" aria-labelledby="charges-title">
        <div class="section-heading">
            <span class="section-icon" aria-hidden="true"><x-admin.icon name="wallet" /></span>
            <div><span class="section-kicker">Movimientos por pagar</span><h2 id="charges-title">Cargos</h2><p>Aquí puedes ver todos tus cargos, su estado y detalles de facturación.</p></div>
        </div>
        @if($mercadopago_checkout_blocked)
            <p class="field-error checkout-error" role="status">
                {{ $errors->has('checkout') ? $errors->first('checkout') : 'El pago en línea no está disponible para esta cuenta. Contacta a ACERCA.' }}
            </p>
        @endif
        <div class="charges-list">
            @forelse($charges as $charge)
                <article id="charge-{{ $charge['id'] }}" class="charge-card charge-{{ $charge['status'] }} {{ in_array($charge['status'], ['pending', 'partial', 'overdue'], true) ? 'charge-outstanding' : '' }}" tabindex="-1" aria-labelledby="charge-title-{{ $charge['id'] }}">
                    <header class="charge-header">
                        <span class="charge-icon" aria-hidden="true"><x-admin.icon name="wallet" /></span>
                        <div class="charge-title">
                            <h3 id="charge-title-{{ $charge['id'] }}">{{ $charge['concept'] }}</h3>
                            <div class="charge-badges"><span class="badge charge-kind-badge">{{ $charge['kind_label'] }}</span><span class="badge charge-status-badge status-{{ $charge['status'] }}">{{ $charge['status_label'] }}</span></div>
                        </div>
                        @if($charge['checkout_eligible'])
                            <form class="checkout-action" method="POST" action="{{ route('admin.client-checkout.store', $charge['id']) }}">
                                @formStart('client-checkout-'.$charge['id'])
                                @csrf
                                <button class="checkout-button" type="submit">Pagar con Mercado Pago <x-admin.icon name="external" :size="17" /></button>
                                <p>Serás redirigido a Mercado Pago para completar el pago.</p>
                                @if(old('_form') === 'client-checkout-'.$charge['id'])
                                    @error('checkout')<p class="field-error checkout-error" role="alert">{{ $message }}</p>@enderror
                                @endif
                            </form>
                        @endif
                    </header>
                    <dl class="charge-grid">
                        <div><dt>Importe</dt><dd>{{ $charge['amount'] }}</dd></div>
                        <div><dt>Pagado</dt><dd>{{ $charge['paid'] }}</dd></div>
                        <div><dt>Condonado</dt><dd>{{ $charge['adjusted'] }}@if($charge['adjusted'] !== '$0.00') <small>sin ingreso</small>@endif</dd></div>
                        <div class="charge-balance"><dt>Saldo pendiente</dt><dd>{{ $charge['balance'] }}</dd></div>
                        <div><dt>Vencimiento</dt><dd>{{ $charge['due'] }}</dd></div>
                        <div><dt>Periodo de servicio</dt><dd>{{ $charge['period'] ?? ($charge['pending_period'] ? 'Próximo periodo de suscripción' : '—') }}</dd></div>
                    </dl>
                    @if($charge['partial_contract'])<p class="charge-note">La cobertura se actualizará cuando este cargo quede completamente pagado.</p>@endif
                </article>
            @empty
                <div class="card empty-portal-state"><p class="muted">Todavía no hay cargos registrados.</p></div>
            @endforelse
        </div>
        {{ $charges->links() }}
    </section>

    <section class="economic-section payments-section card" aria-labelledby="payments-title">
        <div class="section-heading">
            <span class="section-icon" aria-hidden="true"><x-admin.icon name="wallet" /></span>
            <div><span class="section-kicker">Movimientos aplicados</span><h2 id="payments-title">Historial de pagos</h2><p>Historial de pagos realizados.</p></div>
        </div>
        @if($payments->count())
            <div class="payments-table" role="table" aria-label="Historial de pagos">
                <div class="payments-head" role="row"><span role="columnheader">Fecha</span><span role="columnheader">Concepto</span><span role="columnheader">Monto</span><span role="columnheader">Método de pago</span><span role="columnheader">Referencia</span></div>
                @foreach($payments as $payment)
                    <article class="payment-row" role="row">
                        <div role="cell" data-label="Fecha"><strong>{{ $payment['date'] }}</strong></div>
                        <div role="cell" data-label="Concepto"><strong>{{ $payment['charge'] ?? $payment['concept'] }}</strong>@if($payment['charge'] && $payment['concept'] !== $payment['charge'])<small>{{ $payment['concept'] }}</small>@endif</div>
                        <div class="payment-value" role="cell" data-label="Monto"><strong>{{ $payment['amount'] }}</strong></div>
                        <div role="cell" data-label="Método de pago"><strong>{{ $payment['origin'] ?? $payment['method'] }}</strong>@if($payment['origin'])<small>{{ $payment['method'] }}</small>@endif</div>
                        <div class="payment-reference" role="cell" data-label="Referencia">{{ $payment['reference'] ?: '—' }}</div>
                    </article>
                @endforeach
            </div>
        @else
            <div class="card empty-portal-state"><p class="muted">Todavía no hay pagos registrados.</p></div>
        @endif
        {{ $payments->links() }}
    </section>
@endif
</div>
@endsection
