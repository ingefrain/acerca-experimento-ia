@if($organization->is_permanent_demo)
<div class="notice">Demo permanente: no se admiten cargos ni pagos nuevos. Los movimientos anteriores se conservan.</div>
@else
<div class="client-billing" data-client-billing>
    @if(auth()->user()->is_super_admin && config('mercadopago.environment') === 'production')
        <section class="card billing-access-card" id="mercadopago-checkout-access" aria-labelledby="mercadopago-access-title">
            <header class="billing-card-heading">
                <span class="billing-heading-icon" aria-hidden="true"><x-admin.icon name="card" /></span>
                <div class="billing-heading-copy">
                    <h2 id="mercadopago-access-title">Mercado Pago</h2>
                    <p>Control de nuevos pagos en línea para esta empresa.</p>
                </div>
                <x-admin.badge :status="$organization->mercadopago_checkout_blocked ? 'inactive' : 'active'">
                    {{ $organization->mercadopago_checkout_blocked ? 'Bloqueado' : 'Habilitado' }}
                </x-admin.badge>
            </header>

            @if($organization->mercadopago_checkout_blocked)
                <x-admin.alert variant="warning">
                    <div>
                        <strong>Esta empresa no puede iniciar nuevos pagos con Mercado Pago.</strong>
                        <p>Los cargos, pagos y suscripciones existentes no se modifican.</p>
                    </div>
                </x-admin.alert>
                @if($organization->mercadopago_checkout_blocked_at)
                    <p class="muted billing-access-audit">Bloqueado el {{ $organization->mercadopago_checkout_blocked_at->setTimezone(config('acerca.timezone'))->format('d/m/Y H:i') }} por {{ $organization->mercadoPagoCheckoutBlocker?->name ?? 'Usuario retirado' }}.</p>
                @endif
            @endif

            <form class="billing-access-form" method="POST" action="{{ route('admin.organizations.mercadopago-checkout.update', $organization) }}">
                @formStart(hash('sha256', route('admin.organizations.mercadopago-checkout.update', $organization).'|resources/views/admin/saas/client-billing.blade.php:mercadopago-checkout'))
                @csrf
                @method('PATCH')
                <x-admin.switch name="mercadopago_checkout_blocked" label="Bloquear pagos con Mercado Pago" :checked="$organization->mercadopago_checkout_blocked" id="mercadopago_checkout_blocked" on="Bloqueado" off="Habilitado" />
                <p class="billing-access-help">Este control sólo impide iniciar nuevos pagos mediante Mercado Pago. No suspende la empresa, no cancela suscripciones y no elimina cargos ni pagos existentes. Las solicitudes ya iniciadas y las Orders existentes pueden procesarse y liquidarse normalmente.</p>
                <button type="submit"><x-admin.icon name="lock" :size="16" /> Guardar acceso a Mercado Pago</button>
            </form>
        </section>
    @endif

    <section class="client-charges-section" aria-labelledby="client-charges">
        <header class="billing-list-heading">
            <span class="billing-heading-icon" aria-hidden="true"><x-admin.icon name="receipt" /></span>
            <div>
                <h2 id="client-charges">Cargos</h2>
                <p>Administra los cargos pendientes y consulta el historial de esta empresa.</p>
            </div>
        </header>

        <div class="client-charge-list">
            @forelse($clientCharges as $charge)
                @include('admin.saas.charge')
            @empty
                <div class="card billing-empty-state">
                    <span class="billing-heading-icon" aria-hidden="true"><x-admin.icon name="receipt" /></span>
                    <div><h3>Sin cargos registrados</h3><p>Cuando crees un cargo aparecerá aquí.</p></div>
                </div>
            @endforelse
        </div>
        {{ $clientCharges->links() }}
    </section>

    <form class="card create-charge-card" method="POST" action="{{ route('admin.charges.store', $organization) }}">
        @formStart(hash('sha256', (route('admin.charges.store', $organization)).'|resources/views/admin/saas/organization-sections.blade.php:3'))
        @csrf
        <header class="billing-card-heading">
            <span class="billing-heading-icon" aria-hidden="true"><x-admin.icon name="plus" /></span>
            <div class="billing-heading-copy">
                <h2>Crear cargo</h2>
                <p>Genera un nuevo cargo para esta empresa.</p>
            </div>
        </header>
        <p class="form-required-note">* Campos obligatorios. Los demás son opcionales.</p>
        <div class="create-charge-grid">
            @if(!auth()->user()->isCommercialExecutive())
            <label>Tipo de cargo *
                <select name="kind" required @fieldAttributes('kind', false)>
                    <option value="subscription" @selected($formState->old('kind', 'subscription') === 'subscription')>Mensualidad / periodo de suscripción</option>
                    <option value="manual" @selected($formState->old('kind') === 'manual')>Extraordinario / no contractual</option>
                </select>
                @fieldError('kind')
            </label>
            <label>Suscripción
                <select name="subscription_id" @fieldAttributes('subscription_id', false)>
                    <option value="" @selected($formState->hasOld('subscription_id') ? (string) $formState->old('subscription_id') === '' : false)>Sin suscripción</option>
                    @foreach($clientSubscriptions->getCollection()->prepend($organization->currentSubscription)->filter()->unique('id') as $subscription)
                        <option value="{{ $subscription->id }}" @selected($formState->hasOld('subscription_id') ? (string) $formState->old('subscription_id') === (string) $subscription->id : $subscription->is_current)>#{{ $subscription->id }} · {{ $subscription->plan->name }}</option>
                    @endforeach
                </select>
                @fieldError('subscription_id')
            </label>
            @else<input type="hidden" name="kind" value="manual"><p>Cargo extraordinario · MXN</p>@endif
            <label>Importe MXN *
                <input type="number" name="amount" min="0.01" step="0.01" required value="{{ $formState->old('amount') }}" @fieldAttributes('amount', false)>
                @fieldError('amount')
            </label>
            <label>Vencimiento *
                <input type="date" name="due_date" required value="{{ $formState->old('due_date') }}" @fieldAttributes('due_date', false)>
                @fieldError('due_date')
            </label>
            <label class="field-full">Concepto *
                <input name="concept" maxlength="255" required placeholder="Ej. Puesta en operación, Cargo adicional, etc." value="{{ $formState->old('concept') }}" @fieldAttributes('concept', false)>
                @fieldError('concept')
            </label>
        </div>
        <footer class="create-charge-footer">
            @if($organization->currentSubscription && app(\App\Services\LoyaltyCommercial::class)->surchargeCents($organization->currentSubscription) > 0)
              <p>Nueva mensualidad contractual: <strong>{{ \App\Services\Money::format(app(\App\Services\LoyaltyCommercial::class)->monthlyCents($organization->currentSubscription)) }}</strong>, incluido el suplemento de Fidelización. Las órdenes existentes conservan su importe.</p>
            @endif
            <p>La cobertura sólo cambia cuando una mensualidad queda totalmente pagada. Los cargos extraordinarios nunca modifican la suscripción.</p>
            <button type="submit"><x-admin.icon name="plus" :size="16" /> Crear cargo</button>
        </footer>
    </form>

    <section class="card client-payments-card" id="client-payments" aria-labelledby="client-payments-title">
        <header class="billing-card-heading">
            <span class="billing-heading-icon" aria-hidden="true"><x-admin.icon name="card" /></span>
            <div class="billing-heading-copy"><h2 id="client-payments-title">Pagos recibidos</h2><p>Historial de pagos registrados para esta empresa.</p></div>
        </header>
        <div class="client-payment-list">
            @forelse($clientPayments as $payment)
                <article class="client-payment-row">
                    <div class="client-payment-primary">
                        <strong>{{ \App\Services\Money::format(\App\Services\Money::cents($payment->amount)) }}</strong>
                        <span aria-hidden="true">·</span>
                        <time datetime="{{ $payment->paid_at->toIso8601String() }}">{{ $payment->paid_at->setTimezone(config('acerca.timezone'))->format('d/m/Y') }}</time>
                        <span aria-hidden="true">·</span>
                        <span>{{ $payment->concept }}</span>
                    </div>
                    <p>{{ \App\Models\Payment::METHODS[$payment->payment_method] ?? $payment->payment_method }} · {{ $payment->reference ?: 'Sin referencia' }} · Registró {{ $payment->creator?->name ?? 'Usuario retirado' }}</p>
                    @if($payment->notes)<small>{{ $payment->notes }}</small>@endif
                    <span class="client-payment-chevron" aria-hidden="true"><x-admin.icon name="chevron" :size="16" /></span>
                </article>
            @empty
                <p class="billing-empty-copy">Sin pagos registrados.</p>
            @endforelse
        </div>
        {{ $clientPayments->links() }}
    </section>
</div>

@endif
