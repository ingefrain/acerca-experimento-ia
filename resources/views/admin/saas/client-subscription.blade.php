@include('admin.agenda.errors')
<link rel="stylesheet" href="{{ asset('assets/admin/commercial.css') }}">
<div class="section-heading" id="client-commercial"><h2>Resumen comercial</h2></div>
<div class="card"><x-admin.subscription-status :status="app(\App\Services\SubscriptionStatusService::class)->status($organization)" /><p>Saldo pendiente: <strong>{{ \App\Services\Money::format(\App\Services\Money::cents(number_format((float)$organization->balance_total,2,'.',''))) }}</strong></p><p>Usuarios: {{ $organization->users->count() }} · Citas: {{ $organization->appointments()->count() }} · Smart Links: {{ $organization->smartLinks()->count() }}</p><p class="muted">Actividad básica: negocio creado {{ $organization->created_at->format('d/m/Y') }}, actualizado {{ $organization->updated_at->format('d/m/Y') }}.</p></div>
@if($organization->is_permanent_demo)
<div class="notice"><strong>Demo permanente sin cargos</strong><p>Todos los servicios incluidos, sin vencimiento. Se conservan los datos y movimientos históricos; no se generan cargos nuevos.</p></div>
@else
@if(auth()->user()->is_super_admin && ($reactivation['eligible'] ?? false))
<section class="card" id="reactivate-subscription" aria-labelledby="reactivate-subscription-title">
<h2 id="reactivate-subscription-title">Reactivar suscripción</h2>
<p>El negocio está habilitado y no tiene cargos pendientes. Esta acción inicia un periodo manual nuevo hasta <strong>{{ $reactivation['paid_through']->setTimezone(config('acerca.timezone'))->format('d/m/Y') }}</strong>. No registra ni cobra un pago.</p>
<form method="POST" action="{{ route('admin.subscriptions.reactivate', $organization) }}">
@formStart(hash('sha256', route('admin.subscriptions.reactivate', $organization).'|manual-subscription-reactivation:v1'))
@csrf
<label for="reactivation-reason">Motivo de la reactivación *</label>
<textarea id="reactivation-reason" name="reason" required maxlength="500" @fieldAttributes('reason', true)>{{ $formState->old('reason') }}</textarea>
@fieldError('reason')
<label><input type="checkbox" name="confirm" value="1" required @checked($formState->old('confirm'))> Confirmo que verifiqué que no hay adeudos y autorizo conceder cobertura hasta la fecha indicada.</label>
@fieldError('confirm')
@fieldError('reactivation')
<button type="submit">Reactivar por un periodo</button>
</form>
</section>
@elseif(auth()->user()->is_super_admin && filled($reactivation['reason'] ?? null))
<div class="notice"><strong>Reactivación no disponible</strong><p>{{ $reactivation['reason'] }}</p></div>
@endif
@if(auth()->user()->is_super_admin && app(\App\Services\PermanentDemo::class)->available())
<form method="POST" action="{{ route('admin.subscriptions.permanent-demo', $organization) }}" class="card">
@formStart(hash('sha256', route('admin.subscriptions.permanent-demo', $organization).'|permanent-demo'))
@csrf
<h2>Demo permanente en efra.biz</h2><p>Habilita todos los servicios sin vencimiento ni cargos nuevos. Conserva usuarios, contenido y movimientos anteriores. Incluye hasta 2,000 fichas publicadas; las demás capacidades no tienen límite. No incluye dispositivos físicos.</p>
<button type="submit">Convertir a demo permanente sin cargos</button>
</form>
@endif
@if($current = $organization->currentSubscription)
@if($current->is_free_trial)
@include('admin.saas.trial-evaluation', ['evaluation' => $current,
    'canChange' => auth()->user()->can('commercial-action', 'admin.subscriptions.trial-offer'),
    'evaluationAction' => route('admin.subscriptions.trial-offer', $organization),
    'evaluationOffers' => $plans->filter(fn($offer) => $offer->is_active && $offer->price > 0 && $offer->currency === 'MXN' && $offer->billing_interval === 'monthly' && $offer->solutions()->exists())])
@endif
@include('admin.commercial.contract', ['contract' => $current])
<div class="card">@include('admin.saas.provider-status', ['subscription' => $current])
@can('internal')@include('admin.saas.cancellation', ['subscription'=>$current])@endcan
</div>
@if($current->billing_mode === 'manual' && auth()->user()->is_super_admin)
<form class="card" method="POST" action="{{ route('admin.subscriptions.update',$current) }}">
@formStart(hash('sha256', (route('admin.subscriptions.update',$current)).'|resources/views/admin/saas/organization-sections.blade.php:1'))
<p class="form-required-note">* Campos obligatorios. Los demás son opcionales.</p>
@php
    $editableStatuses = \App\Models\Subscription::STATUSES;
    if (in_array($organization->effective_status, ['expired', 'past_due', 'suspended'], true)) {
        unset($editableStatuses['active']);
    }
@endphp
@csrf @method('PATCH')<h2>Suscripción vigente · {{ $current->plan->name }}</h2><p>{{ \App\Services\Money::format(\App\Services\Money::cents($current->amount)) }} · {{ \App\Models\Plan::INTERVALS[$current->billing_interval] }}</p><div class="grid"><label>Estado * <select name="status" required @fieldAttributes('status', false)>@foreach(auth()->user()->isCommercialExecutive() ? array_intersect_key(\App\Models\Subscription::STATUSES, array_flip(['trial','active'])) : $editableStatuses as $value=>$label)<option value="{{ $value }}"  @selected($formState->hasOld('status') ? (string) $formState->old('status') === (string) (($value)) : ($current->status===$value))>{{ $label }}</option>@endforeach</select>@fieldError('status')</label><label>Próxima renovación<input type="date" name="renews_at" value="{{ $formState->old('renews_at', ($current->renews_at?->setTimezone(config('acerca.timezone'))->toDateString())) }}" @fieldAttributes('renews_at', false)>@fieldError('renews_at')</label><details><summary>Terminación interna avanzada</summary><label>Fin (inclusive, hora local)<input type="date" name="ends_at" value="{{ $formState->old('ends_at', ($current->ends_at?->setTimezone(config('acerca.timezone'))->toDateString())) }}" @fieldAttributes('ends_at', false)>@fieldError('ends_at')</label><p class="muted">Sólo para una terminación real. Para dejar de renovar usa la cancelación al finalizar.</p></details></div><label>Notas internas<textarea name="notes" @fieldAttributes('notes', false)>{{ $formState->old('notes', ($current->notes)) }}</textarea>@fieldError('notes')</label><button type="submit">Guardar estado comercial</button></form>
@endif
@endif
<form class="card" method="POST" action="{{ route('admin.subscriptions.store',$organization) }}">
@php($hasFreeTrial = $organization->subscriptions()->where('is_free_trial', true)->exists())
@if(!$hasFreeTrial)
@include('admin.commercial.plan-select', ['selectorPlans' => $plans->filter(fn($offer) => $offer->is_active && $offer->price > 0 && $offer->currency === 'MXN' && $offer->billing_interval === 'monthly'), 'selectorName' => 'trial_offer_plan_id', 'selectorTitle' => 'Oferta que probará durante 30 días', 'selectedPlanId' => old('trial_offer_plan_id', ''), 'selectorRequired' => false])
@endif
@php($plans = $hasFreeTrial ? $plans->reject(fn($plan) => $plan->slug === \App\Services\FreeTrial::PLAN) : $plans)
@php($futureSelection = $organization->subscriptions()->whereNotNull('trial_subscription_id')->where('status', '!=', 'cancelled')->with('plan')->first())
@if($futureSelection)
    <p>Plan futuro: <strong>{{ $futureSelection->plan->name }}</strong>. La prueba mantiene sus fechas y capacidades.</p>
    @if(app(\App\Services\FreeTrial::class)->replaceable($futureSelection))
        <input type="hidden" name="previous_selection_id" value="{{ $futureSelection->id }}">
        <label>Motivo del cambio <input name="change_reason" required maxlength="500"></label>
        <label><input type="checkbox" name="confirm_replacement" value="1" required> Confirmo cambiar la preferencia sin generar cargos.</label>
    @else
        <p>Esta selección tiene una orden, pagos o una operación pendiente de conciliación; revisa su estado antes de sustituirla.</p>
    @endif
@endif
@formStart(hash('sha256', (route('admin.subscriptions.store',$organization)).'|resources/views/admin/saas/organization-sections.blade.php:2'))
<p class="form-required-note">* Campos obligatorios. Los demás son opcionales.</p>
@csrf<h2>{{ $current?->is_free_trial ? 'Seleccionar plan para después de la prueba' : 'Asignar nueva suscripción' }}</h2><p class="muted">@if($current?->is_free_trial) Guardas una preferencia para contratar después, sin deuda ni checkout. Los campos de estado y fechas no cambian tu prueba ni activan el plan futuro. @else La anterior pasa al historial. El importe y periodo se copian del plan. Si eliges Prueba, finalizará {{ config('mercadopago.trial_days') }} días después del inicio y esa será su fecha de renovación. No se genera un cargo automático. @endif</p><div class="grid">@include('admin.commercial.plan-select', ['selectorPlans' => $plans, 'selectorName' => 'plan_id', 'selectorTitle' => $current?->is_free_trial ? 'Plan que desea contratar después' : 'Plan a contratar', 'selectedPlanId' => $formState->old('plan_id', $futureSelection?->plan_id ?? '')])<label>Estado * <select name="status" required @fieldAttributes('status', false)>@foreach(auth()->user()->isCommercialExecutive() ? array_intersect_key(\App\Models\Subscription::STATUSES, array_flip(['trial','active'])) : \App\Models\Subscription::STATUSES as $value=>$label)<option value="{{ $value }}"  @selected($formState->hasOld('status') ? (string) $formState->old('status') === (string) (($value)) : ($value==='active'))>{{ $label }}</option>@endforeach</select>@fieldError('status')</label><label>Inicio * <input name="starts_at" type="date" value="{{ $formState->old('starts_at', (now(config('acerca.timezone'))->toDateString())) }}" required @fieldAttributes('starts_at', false)>@fieldError('starts_at')</label><label>Renovación<input name="renews_at" type="date" value="{{ $formState->old('renews_at') }}" @fieldAttributes('renews_at', false)>@fieldError('renews_at')</label></div><label>Notas internas<textarea name="notes" @fieldAttributes('notes', false)>{{ $formState->old('notes', '') }}</textarea>@fieldError('notes')</label><button type="submit">{{ $current?->is_free_trial ? 'Guardar preferencia sin cargos' : 'Asignar plan' }}</button></form>
<details class="card"><summary>Historial de suscripciones</summary>@foreach($clientSubscriptions as $subscription)<p>{{ $subscription->plan->name }} · {{ \App\Services\Money::format(\App\Services\Money::cents($subscription->amount)) }} · {{ \App\Models\Plan::INTERVALS[$subscription->billing_interval] }} · {{ \App\Models\Subscription::STATUSES[$subscription->status] }} {{ $subscription->is_current ? '(vigente)' : '(histórica)' }}</p>@endforeach{{ $clientSubscriptions->links() }}</details>

@endif
