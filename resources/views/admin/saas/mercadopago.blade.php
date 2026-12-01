@extends('layouts.admin')
@section('title', 'Mercado Pago · Pruebas')
@section('content')
@include('admin.agenda.errors')
@php
    $selectedVersion = $versions->first();
    $periodicity = match ($selectedVersion->billing_interval) {
        'monthly' => 'Mensual',
        'yearly' => 'Anual',
        default => $selectedVersion->billing_interval,
    };
@endphp
<div class="card">
    <p class="badge">
        Mercado Pago Sandbox
    </p>
    <h2>{{ $organization->name }}</h2>
    <p><strong>Sólo tarjetas y compradores de prueba.</strong></p>
    <p>Entorno: {{ config('mercadopago.environment') }} · {{ config('mercadopago.enabled') ? 'Habilitado' : 'Deshabilitado' }}.</p>
    <p>La tarjeta se captura en campos seguros de Mercado Pago. ACERCA no recibe el número completo ni el CVV.</p>
</div>

<section class="card mp-plan-summary" aria-labelledby="mp-plan-summary-title">
    <div class="section-heading">
        <div><p class="eyebrow">Plan asociado</p><h2 id="mp-plan-summary-title">{{ $selectedVersion->plan->name }}</h2></div>
        <span class="badge badge-soon">Sandbox</span>
    </div>
    <dl class="mp-plan-details">
        <div><dt>Plan</dt><dd>{{ $selectedVersion->plan->name }}</dd></div>
        <div><dt>Precio</dt><dd>${{ number_format((float) $selectedVersion->amount, 2) }} {{ $selectedVersion->currency }}</dd></div>
        <div><dt>Periodicidad</dt><dd>{{ $periodicity }}</dd></div>
        <div><dt>Prueba gratuita</dt><dd>{{ $selectedVersion->trial_days }} días</dd></div>
        <div><dt>Environment</dt><dd>Sandbox</dd></div>
        <div><dt>BillingPlanVersion</dt><dd>{{ $selectedVersion->id }}</dd></div>
    </dl>
    @if($versions->count() > 1)
    <p class="muted">Hay {{ $versions->count() }} versiones elegibles. Podrás confirmar la versión en el paso de creación de preapproval.</p>
    @endif
</section>

<form class="card mp-tokenizer" id="form-checkout" autocomplete="off" data-mp-tokenizer data-public-key="{{ $publicKey }}" data-amount="{{ $selectedVersion->amount }}" data-provider-environment="{{ config('mercadopago.environment') }}" data-requires-identification="{{ $requiresIdentification ? 'true' : 'false' }}">
    <h2>1. Tokenizar tarjeta de prueba</h2>
    <p class="muted">Esta acción sólo genera un token efímero. No crea una suscripción ni realiza un cobro.</p>
    <div class="grid">
        <div><label for="form-checkout__cardNumber">Número de tarjeta de prueba *</label><div id="form-checkout__cardNumber" class="mp-secure-field"></div></div>
        <div><label for="form-checkout__expirationDate">Vencimiento *</label><div id="form-checkout__expirationDate" class="mp-secure-field"></div></div>
        <div><label for="form-checkout__securityCode">Código de seguridad de prueba *</label><div id="form-checkout__securityCode" class="mp-secure-field"></div></div>
        <label>Nombre del titular de prueba *<input id="form-checkout__cardholderName" type="text" autocomplete="off" required></label>
        <label>Emisor *<select id="form-checkout__issuer" required></select></label>
        <label>Cuotas *<select id="form-checkout__installments" required></select></label>
        @if($requiresIdentification)
        <label>Tipo de identificación *<select id="form-checkout__identificationType" required></select></label>
        <label>Identificación de prueba *<input id="form-checkout__identificationNumber" type="text" autocomplete="off" required></label>
        @endif
        <label>Email del comprador de prueba *<input id="form-checkout__cardholderEmail" type="email" autocomplete="off" required></label>
    </div>
    <button id="mp-tokenize" type="submit" disabled>Generar card token</button>
    <progress id="mp-token-progress" class="progress-bar" aria-label="Mercado Pago está procesando" hidden>Cargando…</progress>
    <p id="mp-token-status" class="muted" role="status" aria-live="polite">Inicializando campos seguros de Mercado Pago…</p>
</form>

<form class="card" id="mp-subscription-form" method="POST" action="{{ route('admin.mercadopago.start', $organization) }}" autocomplete="off" hidden>
@formStart(hash('sha256', (route('admin.mercadopago.start', $organization)).'|resources/views/admin/saas/mercadopago.blade.php:0'))
    @csrf
    <input type="hidden" name="idempotency_key" value="{{ $idempotencyKey }}">
    <input type="hidden" name="payer_email" id="mp-payer-email">
    <input type="hidden" name="card_token_id" id="mp-card-token">
    <h2>2. Suscripción preparada</h2>
    <p>Card token generado y conservado sólo en esta página.</p>
    <label>Plan sincronizado *
        <select name="billing_plan_version_id" required @fieldAttributes('billing_plan_version_id', false)>
            @foreach($versions as $version)
            <option value="{{ $version->id }}" @selected($formState->hasOld('billing_plan_version_id') ? (string) $formState->old('billing_plan_version_id') === (string) $version->id : false)>{{ $version->plan->name }} · v{{ $version->version }} · {{ $version->amount }} {{ $version->currency }} · {{ $version->billing_interval }} · {{ $version->trial_days }} días de prueba</option>
            @endforeach
        </select>
        @fieldError('billing_plan_version_id')
    </label>
    <p class="muted">El token no se muestra ni se guarda. Si recargas la página, deberás generarlo nuevamente.</p>
    <button id="mp-create-preapproval" type="button" disabled>Crear preapproval sandbox</button>
    <p id="mp-preapproval-status" class="muted" role="status" aria-live="polite">Genera primero un card token de prueba.</p>
</form>

@if(config('mercadopago.environment') === 'sandbox'
    && in_array((string) $organization->id, array_map('strval', config('mercadopago.sandbox_organization_ids', [])), true)
    && session('mercadopago_payload_debug'))
@php($payloadDebug = session('mercadopago_payload_debug'))
<section class="card" aria-labelledby="mp-payload-debug-title">
    <h2 id="mp-payload-debug-title">Diagnóstico sandbox del payload final</h2>
    <p><strong>payer_email final enviado:</strong> {{ $payloadDebug['payer_email'] }}</p>
    <p>Longitud: {{ $payloadDebug['payer_email_length'] }} · contiene @: {{ $payloadDebug['payer_email_contains_at'] ? 'sí' : 'no' }} · numérico: {{ $payloadDebug['payer_email_is_numeric'] ? 'sí' : 'no' }} · dominio testuser: {{ $payloadDebug['payer_email_domain_is_testuser'] ? 'sí' : 'no' }}</p>
    <p>payer_id presente: {{ $payloadDebug['payer_id_present'] ? 'sí' : 'no' }} · buyerTestUserId presente: {{ $payloadDebug['buyer_test_user_id_present'] ? 'sí' : 'no' }} · buyer ID fuera de payer_email: {{ $payloadDebug['known_buyer_id_outside_payer_email'] ? 'sí' : 'no' }}</p>
    <p>Card token presente: {{ $payloadDebug['card_token_id_present'] ? 'sí' : 'no' }}. El token no se muestra.</p>
</section>
@endif

<div class="card"><h2>Últimas operaciones</h2>
@forelse($operations as $operation)
    <p>{{ $operation->created_at->format('d/m/Y H:i') }} · {{ $operation->kind }} · {{ $operation->status }}<br><small>{{ $operation->id }}</small>
        @if($operation->last_error)<br>{{ $operation->last_error }}@endif</p>
    @if($operation->kind === 'create_subscription' && $operation->provider_resource_id)
    <form method="POST" action="{{ route('admin.mercadopago.sync', $operation) }}">
@formStart(hash('sha256', (route('admin.mercadopago.sync', $operation)).'|resources/views/admin/saas/mercadopago.blade.php:1'))
@csrf<button class="btn-secondary" type="submit">Consultar estado remoto</button></form>
    @endif
@empty<p>No hay operaciones.</p>@endforelse
</div>
@endsection

@push('scripts')
<script src="https://sdk.mercadopago.com/js/v2" defer></script>
<script src="{{ asset('assets/admin/mercadopago-tokenization.js') }}?v={{ filemtime(public_path('assets/admin/mercadopago-tokenization.js')) }}" defer></script>
@endpush
