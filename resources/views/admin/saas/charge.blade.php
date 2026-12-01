@php($displayStatus = $charge->displayStatus())
<article class="client-charge client-charge--{{ $displayStatus }}" id="charge-{{ $charge->id }}" aria-labelledby="charge-{{ $charge->id }}-title">
    <header class="client-charge__top">
        <span class="client-charge__icon" aria-hidden="true"><x-admin.icon name="receipt" /></span>
        <div class="client-charge__summary">
            <div class="client-charge__title-line">
                <h3 id="charge-{{ $charge->id }}-title">{{ $charge->concept }}</h3>
                <x-admin.charge-status :status="$displayStatus" />
                <span class="badge client-charge__kind">{{ $charge->kind === 'subscription' ? 'Suscripción' : 'Cargo extraordinario' }}</span>
            </div>
            <p>
                Importe {{ \App\Services\Money::format(\App\Services\Money::cents($charge->amount)) }}
                <span aria-hidden="true">·</span>
                Abonado {{ \App\Services\Money::format($charge->paidCents()) }}
                <span aria-hidden="true">·</span>
                Saldo {{ \App\Services\Money::format($charge->balanceCents()) }}
            </p>
            @if($charge->adjustments->isNotEmpty())
                <p>Condonado {{ \App\Services\Money::format($charge->adjustments->sum(fn ($adjustment) => $adjustment->amountCents())) }} · sin ingreso</p>
            @endif
            <p>Vence {{ $charge->due_date->format('d/m/Y') }}@if($charge->period_start && $charge->period_end)<span aria-hidden="true"> · </span>Periodo {{ $charge->period_start->format('d/m/Y') }} – {{ $charge->period_end->format('d/m/Y') }}@endif</p>
            @if($charge->created_by)<p class="muted">Creó el cargo: {{ $charge->creator?->name ?? 'Usuario retirado' }}</p>@endif
        </div>

        @if(auth()->user()->is_super_admin && ($charge->isDirectlyEditable() || $charge->balanceCents() > 0))
            <div class="client-charge__actions" aria-label="Acciones del cargo {{ $charge->concept }}">
                @if($charge->isDirectlyEditable())
                    <a class="btn btn-secondary btn-sm" href="#charge-{{ $charge->id }}-edit"><x-admin.icon name="edit" :size="15" /> Editar cargo</a>
                @endif
                @if($charge->balanceCents() > 0)
                    <a class="btn btn-success btn-sm" href="#charge-{{ $charge->id }}-payment"><x-admin.icon name="card" :size="15" /> Registrar pago</a>
                    @if($charge->paidCents() === 0)
                        <form method="POST" action="{{ route('admin.charges.cancel', $charge) }}" onsubmit="return confirm('¿Cancelar este cargo sin pagos?')">
                            @formStart(hash('sha256', (route('admin.charges.cancel', $charge)).'|resources/views/admin/saas/charge.blade.php:1'))
                            @csrf
                            @method('PATCH')
                            <button type="submit" class="btn-danger btn-sm"><x-admin.icon name="trash" :size="15" /> Cancelar cargo</button>
                        </form>
                    @endif
                    <a class="btn btn-secondary btn-sm" href="#charge-{{ $charge->id }}-waiver"><x-admin.icon name="edit" :size="15" /> Condonar adeudo</a>
                @endif
            </div>
        @else
            <span class="client-charge__chevron" aria-hidden="true"><x-admin.icon name="chevron" :size="18" /></span>
        @endif
    </header>

    @if(auth()->user()->is_super_admin && ($charge->isDirectlyEditable() || $charge->balanceCents() > 0))
        <div class="client-charge__forms">
            @if($charge->isDirectlyEditable())
                <form class="client-charge__form" id="charge-{{ $charge->id }}-edit" method="POST" action="{{ route('admin.charges.update', [$organization, $charge]) }}">
                    @formStart(hash('sha256', (route('admin.charges.update', [$organization, $charge])).'|resources/views/admin/saas/charge.blade.php:edit'))
                    @csrf
                    @method('PUT')
                    <header class="client-charge__form-heading"><x-admin.icon name="edit" :size="16" /><h4>Editar cargo</h4></header>
                    <p class="form-required-note">* Campos obligatorios. Los demás son opcionales.</p>
                    <div class="edit-charge-grid">
                        <label>Tipo de cargo *
                            <select name="kind" required @fieldAttributes('kind', false)>
                                <option value="subscription" @selected($formState->old('kind', $charge->kind) === 'subscription')>Mensualidad / periodo de suscripción</option>
                                <option value="manual" @selected($formState->old('kind', $charge->kind) === 'manual')>Extraordinario / no contractual</option>
                            </select>
                            @fieldError('kind')
                        </label>
                        <label>Suscripción
                            <select name="subscription_id" @fieldAttributes('subscription_id', false)>
                                <option value="">Sin suscripción</option>
                                @if($organization->currentSubscription)
                                    <option value="{{ $organization->currentSubscription->id }}" @selected((string) $formState->old('subscription_id', $charge->subscription_id) === (string) $organization->currentSubscription->id)>#{{ $organization->currentSubscription->id }} · {{ $organization->currentSubscription->plan->name }}</option>
                                @endif
                            </select>
                            @fieldError('subscription_id')
                        </label>
                        <label>Importe MXN *
                            <input type="number" name="amount" min="0.01" step="0.01" required value="{{ $formState->old('amount', $charge->amount) }}" @fieldAttributes('amount', false)>
                            @fieldError('amount')
                        </label>
                        <label>Vencimiento *
                            <input type="date" name="due_date" required value="{{ $formState->old('due_date', $charge->due_date->toDateString()) }}" @fieldAttributes('due_date', false)>
                            @fieldError('due_date')
                        </label>
                        <label class="field-full">Concepto *
                            <input name="concept" maxlength="255" required value="{{ $formState->old('concept', $charge->concept) }}" @fieldAttributes('concept', false)>
                            @fieldError('concept')
                        </label>
                    </div>
                    <button type="submit">Guardar cambios</button>
                </form>
            @endif

            @if($charge->balanceCents() > 0)
                <form class="client-charge__form" id="charge-{{ $charge->id }}-payment" method="POST" action="{{ route('admin.payments.store', $charge) }}">
                    @formStart(hash('sha256', (route('admin.payments.store', $charge)).'|resources/views/admin/saas/charge.blade.php:0'))
                    @csrf
                    <input type="hidden" name="idempotency_key" value="{{ $formState->old('idempotency_key', (string) \Illuminate\Support\Str::uuid()) }}">
                    <header class="client-charge__form-heading"><x-admin.icon name="box" :size="16" /><h4>Registrar pago manual</h4></header>
                    <p class="form-required-note">* Campos obligatorios. Los demás son opcionales.</p>
                    <div class="payment-charge-grid">
                        <label>Importe MXN *
                            <input name="amount" type="number" min="0.01" step="0.01" max="{{ number_format($charge->balanceCents() / 100, 2, '.', '') }}" required value="{{ $formState->old('amount') }}" @fieldAttributes('amount', false)>
                            @fieldError('amount')
                        </label>
                        <label>Fecha del pago *
                            <input type="date" name="paid_at" value="{{ $formState->old('paid_at', now(config('acerca.timezone'))->toDateString()) }}" max="{{ now(config('acerca.timezone'))->toDateString() }}" required @fieldAttributes('paid_at', false)>
                            @fieldError('paid_at')
                        </label>
                        <label>Método de pago *
                            <select name="payment_method" required @fieldAttributes('payment_method', false)>
                                @foreach(\App\Models\Payment::METHODS as $value => $label)
                                    <option value="{{ $value }}" @selected($formState->hasOld('payment_method') ? (string) $formState->old('payment_method') === (string) $value : false)>{{ $label }}</option>
                                @endforeach
                            </select>
                            @fieldError('payment_method')
                        </label>
                        <label>Referencia
                            <input name="reference" maxlength="255" value="{{ $formState->old('reference') }}" @fieldAttributes('reference', false)>
                            @fieldError('reference')
                        </label>
                        <label class="field-full">Concepto *
                            <input name="concept" maxlength="255" value="{{ $formState->old('concept', $charge->concept) }}" required @fieldAttributes('concept', false)>
                            @fieldError('concept')
                        </label>
                        <label class="field-full">Notas internas
                            <textarea name="notes" placeholder="Agregar notas…" @fieldAttributes('notes', false)>{{ $formState->old('notes', '') }}</textarea>
                            @fieldError('notes')
                        </label>
                    </div>
                    <button type="submit">Registrar pago manual</button>
                </form>
                <form class="client-charge__form" id="charge-{{ $charge->id }}-waiver" method="POST" action="{{ route('admin.charges.waive', $charge) }}">
                    @formStart(hash('sha256', (route('admin.charges.waive', $charge)).'|resources/views/admin/saas/charge.blade.php:waiver'))
                    @csrf
                    <input type="hidden" name="idempotency_key" value="{{ $formState->old('idempotency_key', (string) \Illuminate\Support\Str::uuid()) }}">
                    <header class="client-charge__form-heading"><x-admin.icon name="edit" :size="16" /><h4>Condonar adeudo</h4></header>
                    <p>Saldo actual: <strong>{{ \App\Services\Money::format($charge->balanceCents()) }}</strong>. La condonación no se registra como pago ni como ingreso.</p>
                    <label>Importe a condonar *
                        <input name="amount" type="number" min="0.01" step="0.01" max="{{ number_format($charge->balanceCents() / 100, 2, '.', '') }}" required value="{{ $formState->old('amount', number_format($charge->balanceCents() / 100, 2, '.', '')) }}" {{ $formState->attributes('amount', false) }}>
                    </label>
                    {{ $formState->feedback('amount') }}
                    <label>Motivo obligatorio
                        <textarea name="reason" minlength="8" maxlength="2000" required {{ $formState->attributes('reason', false) }}>{{ $formState->old('reason') }}</textarea>
                    </label>
                    {{ $formState->feedback('reason') }}
                    <label><input type="radio" name="grants_coverage" value="0" @checked((string) $formState->old('grants_coverage', '0') === '0')> A. Condonar saldo sin conceder cobertura</label>
                    @if($charge->kind === 'subscription' && $charge->subscription?->is_current && $charge->subscription?->billing_mode === 'manual' && ! $charge->period_start && ! $charge->period_end)
                        <label><input type="radio" name="grants_coverage" value="1" @checked((string) $formState->old('grants_coverage', '0') === '1')> B. Condonar toda la renovación y evaluar conceder su periodo contractual</label>
                        <label><input type="checkbox" name="coverage_confirmation" value="1" @checked($formState->old('coverage_confirmation'))> Confirmo expresamente que concedo cobertura contractual por esta renovación</label>
                    @endif
                    {{ $formState->feedback('grants_coverage') }}
                    {{ $formState->feedback('coverage_confirmation') }}
                    {{ $formState->feedback('charge') }}
                    <button type="submit" class="btn-danger btn-sm" onclick="return confirm('¿Confirmas registrar esta condonación? Los pagos históricos no cambiarán.')">Registrar condonación</button>
                </form>
            @endif
        </div>
    @endif
    @if($charge->adjustments->isNotEmpty())
        <details class="client-charge__form"><summary>Historial de condonaciones</summary>
            @foreach($charge->adjustments as $adjustment)
                <p>{{ \App\Services\Money::format($adjustment->amountCents()) }} · {{ $adjustment->created_at->setTimezone(config('acerca.timezone'))->format('d/m/Y H:i') }} · {{ $adjustment->creator?->name ?? 'Usuario retirado' }}</p>
                <p>{{ $adjustment->reason }}</p>
                <p>{{ $adjustment->grants_coverage ? 'Concedió cobertura; revisa el periodo contractual del cargo.' : 'Sin cobertura concedida.' }}</p>
            @endforeach
        </details>
    @endif
</article>
