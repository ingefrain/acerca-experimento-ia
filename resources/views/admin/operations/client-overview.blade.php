@php
    // Presentation only: point to the existing screen for the first item needing attention.
    $nextSection = 'summary';
    $nextFragment = '#client-setup';
    if (! $organization->is_active || ! in_array($organization->effective_status, ['active', 'trial'], true)) {
        $nextAction = ($reactivation['eligible'] ?? false) ? 'Reactivar suscripción' : 'Revisar estado y suscripción';
        $nextSection = 'subscription';
        $nextFragment = ($reactivation['eligible'] ?? false) ? '#reactivate-subscription' : '';
    } elseif ($organization->balance_total > 0) {
        $nextAction = 'Revisar saldo pendiente';
        $nextSection = 'billing';
        $nextFragment = '';
    } elseif ($progress['current']) {
        $nextAction = 'Completar: '.$progress['steps'][$progress['current']]['label'];
        $nextFragment = '#setup-'.$progress['current'];
    } elseif (! $progress['completed']) {
        $nextAction = 'Finalizar configuración';
    } else {
        $nextAction = $organization->next_follow_up_at ? 'Revisar seguimiento programado' : 'Programar seguimiento';
        $nextSection = 'followup';
        $nextFragment = '';
    }
    if (auth()->user()->isCommercialExecutive() && $nextSection === 'summary') {
        $nextAction = 'Revisar acceso del cliente';
        $nextSection = 'access';
        $nextFragment = '';
    } elseif (auth()->user()->isCommercialExecutive() && $nextSection === 'followup') {
        $nextAction = 'Consultar seguimiento comercial';
    }
@endphp
@if($billingPresentation ?? false)
<section class="card client-overview" aria-label="Resumen del cliente">
    <dl class="client-overview-facts">
        <div class="client-overview-fact">
            <span class="overview-fact-icon" aria-hidden="true"><x-admin.icon name="users" /></span>
            <div><dt>Cliente</dt><dd>{{ $organization->name }}</dd><small>{{ $organization->contact_name ?: 'Sin contacto registrado' }}</small></div>
        </div>
        <div class="client-overview-fact">
            <span class="overview-fact-icon" aria-hidden="true"><x-admin.icon name="document" /></span>
            <div><dt>Plan</dt><dd>{{ $organization->currentSubscription?->plan?->name ?? 'Sin plan' }}</dd></div>
        </div>
        <div class="client-overview-fact">
            <span class="overview-fact-icon" aria-hidden="true"><x-admin.icon name="layers" /></span>
            <div><dt>Suscripción</dt><dd><x-admin.subscription-status :status="$organization->effective_status ?? 'missing'" /></dd></div>
        </div>
        <div class="client-overview-fact">
            <span class="overview-fact-icon" aria-hidden="true"><x-admin.icon name="wallet" /></span>
            <div><dt>Saldo pendiente</dt><dd>{{ \App\Services\Money::format(\App\Services\Money::cents(number_format((float) $organization->balance_total, 2, '.', ''))) }}</dd></div>
        </div>
        <div class="client-overview-fact">
            <span class="overview-fact-icon" aria-hidden="true"><x-admin.icon name="box" /></span>
            <div><dt>Soluciones contratadas</dt><dd>{{ implode(' · ', $progress['solution_names']) ?: 'Sin snapshot comercial completo' }}</dd></div>
        </div>
    </dl>
    <div class="client-next-action">
        <span class="client-next-icon" aria-hidden="true"><x-admin.icon name="sparkles" /></span>
        <div><span class="overview-eyebrow">Siguiente acción recomendada</span><strong>{{ $nextAction }}</strong></div>
        <a class="btn" href="{{ route('admin.organizations.show', [$organization, 'section'=>$nextSection]).$nextFragment }}">Continuar <x-admin.icon name="chevron" :size="16" /></a>
    </div>
</section>
@else
<section class="card client-overview" aria-label="Resumen del cliente">
    <div class="client-overview-heading"><div><p class="overview-eyebrow">Cliente</p><h2>{{ $organization->name }}</h2><p class="muted">{{ $organization->contact_name ?: 'Sin contacto registrado' }}</p></div><x-admin.health :status="$health['health']" /></div>
    <dl class="client-overview-facts">
        <div><dt>Plan</dt><dd>{{ $organization->currentSubscription?->plan?->name ?? 'Sin plan' }}</dd></div>
        <div><dt>Suscripción</dt><dd><x-admin.subscription-status :status="$organization->effective_status ?? 'missing'" /></dd></div>
        <div><dt>Saldo pendiente</dt><dd>{{ \App\Services\Money::format(\App\Services\Money::cents(number_format((float) $organization->balance_total, 2, '.', ''))) }}</dd></div>
        <div><dt>Soluciones contratadas</dt><dd>{{ implode(' · ', $progress['solution_names']) ?: 'Sin snapshot comercial completo' }}</dd></div>
    </dl>
    <div class="client-next-action"><div><span class="overview-eyebrow">Siguiente acción recomendada</span><strong>{{ $nextAction }}</strong></div><a class="btn" href="{{ route('admin.organizations.show', [$organization, 'section'=>$nextSection]).$nextFragment }}">Continuar <x-admin.icon name="chevron" :size="16" /></a></div>
</section>
@endif
