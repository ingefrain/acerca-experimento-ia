@extends('layouts.admin')
@section('title', 'Crear cliente')
@section('subtitle', 'Alta guiada · Operación interna ACERCA')
@section('content')
<div class="page-intro"><div><h2>Todo listo para su primer acceso</h2><p>Negocio, usuario y plan en una sola operación. El cliente elegirá su propia contraseña.</p></div><a class="btn btn-secondary" href="{{ route('admin.clients.index') }}">Volver a clientes</a></div>
@include('admin.agenda.errors')
@if(auth()->user()->is_super_admin && $plans->isEmpty())<div class="notice">Primero <a href="{{ route('admin.plans.index') }}">crea un plan activo</a> y vuelve a esta pantalla.</div>@endif
<form method="POST" action="{{ route('admin.clients.store') }}" class="onboarding-form">
@formStart(hash('sha256', (route('admin.clients.store')).'|resources/views/admin/onboarding/create.blade.php:0'))
<p class="form-required-note">* Campos obligatorios. Los demás son opcionales.</p>
@csrf
<section class="card"><h2>Captación comercial</h2>@include('admin.onboarding.acquisition')</section>
@php($useBusinessEmail = (string) $formState->old('use_business_email', '1') === '1')
<section class="card"><span class="step-kicker">01 · NEGOCIO</span><h2>Datos del cliente</h2><div class="grid">
@foreach(['name'=>'Nombre del negocio','business_type'=>'Tipo de negocio','contact_name'=>'Persona de contacto','phone'=>'Teléfono','email'=>'Correo del negocio'] as $key=>$label)
<div><label for="org-{{ $key }}">{{ $label }}{{ $key === 'name' || ($key === 'email' && $useBusinessEmail) ? ' *' : '' }}</label><input id="org-{{ $key }}" name="organization[{{ $key }}]" value="{{ $formState->old('organization.'.$key) }}" maxlength="255" type="{{ $key==='email' ? 'email' : ($key==='phone' ? 'tel' : 'text') }}" @required($key === 'name' || ($key === 'email' && $useBusinessEmail)) @fieldAttributes('organization['.($key).']', true)>@fieldError('organization['.($key).']')</div>
@endforeach
</div><p class="muted">La dirección pública se genera automáticamente a partir del nombre y queda estable después de crear el cliente.</p>
<label for="org-address">Dirección</label><textarea id="org-address" name="organization[address]" maxlength="2000" @fieldAttributes('organization[address]', true)>{{ $formState->old('organization.address') }}</textarea>@fieldError('organization[address]')
<x-admin.switch :required="true" :form-state="$formState" name="organization[is_active]" label="Estado operativo" :checked="$formState->old('organization.is_active','1')=='1'" id="org-active" on="Activo" off="Inactivo" />
</section>
<section class="card"><span class="step-kicker">02 · UBICACIÓN OPCIONAL</span><h2>Sucursal inicial</h2><x-admin.switch :required="true" :form-state="$formState" name="branch[enabled]" label="¿Crear una sucursal?" :checked="$formState->old('branch.enabled')=='1'" id="branch-enabled" on="Sí, crear sucursal" off="Sin sucursal por ahora" /><p class="muted">Nombre y slug son obligatorios sólo si eliges crearla.</p><div class="grid">
@foreach(['name'=>'Nombre','slug'=>'Slug','address'=>'Dirección','phone'=>'Teléfono','email'=>'Correo'] as $key=>$label)<div><label for="branch-{{ $key }}">{{ $label }}</label><input id="branch-{{ $key }}" name="branch[{{ $key }}]" @if(in_array($key,['name','slug'])) data-required-when="branch[enabled]" @endif value="{{ $formState->old('branch.'.$key) }}" type="{{ $key==='email' ? 'email' : ($key==='phone' ? 'tel' : 'text') }}" maxlength="255" @fieldAttributes('branch['.($key).']', true)>@fieldError('branch['.($key).']')</div>@endforeach
</div></section>
<section class="card"><span class="step-kicker">03 · PRIMER ACCESO</span><h2>Administrador del cliente</h2><div class="grid"><div><label for="user-name">Nombre *</label><input id="user-name" name="user[name]" value="{{ $formState->old('user.name') }}" maxlength="255" required @fieldAttributes('user[name]', true)>@fieldError('user[name]')</div><div>
<input type="hidden" name="use_business_email" value="0">
<label class="check" for="use-business-email"><input id="use-business-email" type="checkbox" name="use_business_email" value="1" @checked($useBusinessEmail) aria-controls="access-email-fields" aria-describedby="business-email-help"> Usar el correo del negocio para el acceso</label>
@fieldError('use_business_email')
<p id="business-email-help" class="muted" @if(!$useBusinessEmail) hidden @endif>El administrador accederá con el correo indicado en Datos del cliente.</p>
<div id="access-email-fields" @if($useBusinessEmail) hidden @endif><label for="user-email">Correo de acceso *</label><input id="user-email" type="email" name="user[email]" value="{{ $formState->old('user.email') }}" maxlength="255" @required(!$useBusinessEmail) @disabled($useBusinessEmail) @fieldAttributes('user[email]', true)></div>
@fieldError('user[email]')</div></div><x-admin.switch :required="true" :form-state="$formState" name="user[is_active]" label="Acceso al negocio" :checked="$formState->old('user.is_active','1')=='1'" id="user-active" on="Activo · generar enlace de activación" off="Inactivo · preparar cuenta sin entregar acceso" /><p class="muted">Se crea una cuenta nueva exclusivamente para este negocio. Si ya tiene una cuenta, no se modificará: podrás vincularla desde Usuarios. El enlace se genera sólo si el negocio y el acceso están activos.</p></section>
<section class="card" id="trial-fields"><span class="step-kicker">04 · PRUEBA GRATUITA</span><h2>30 días para conocer ACERCA</h2>
<div class="notice"><strong>Este cliente contará con 30 días de prueba gratuita desde su registro. No es necesario registrar un pago ahora.</strong>
@include('admin.commercial.plan-select', ['selectorPlans' => $plans->filter(fn($plan) => $plan->price > 0 && $plan->currency === 'MXN' && $plan->billing_interval === 'monthly'), 'selectorName' => 'trial_offer_plan_id', 'selectorTitle' => 'Oferta que probará durante 30 días', 'selectedPlanId' => old('trial_offer_plan_id', '')])
<p>Sólo se habilitarán las soluciones y capacidades de esa oferta. No se selecciona ni cobra automáticamente un plan futuro. Reseñas NFC no incluye dispositivos físicos.</p>
<p>Si lo registras ahora, la prueba finalizará el <strong>{{ $trialPeriod[1]->format('d/m/Y H:i') }}</strong> ({{ config('acerca.timezone') }}).</p>
<p>La cobertura pagada podrá comenzar a partir de esa fecha, únicamente con un plan elegido y pago confirmado. El cliente puede guardar su plan futuro durante la prueba sin generar cargos. Al terminar, revisará las condiciones antes de generar una orden y pagar. No habrá cobro automático.</p>
<p class="muted">Las fechas definitivas se calculan al guardar y se muestran en la confirmación.</p></div></section>
@if(auth()->user()->is_super_admin)
<details class="card" @if($formState->old('onboarding_mode') === 'administrative') open @endif><summary>Alta administrativa especial</summary>
<p class="muted">Sólo para acuerdos especiales. El alta ordinaria inicia la prueba gratuita.</p>
<label for="onboarding-mode">Modalidad de alta</label><select id="onboarding-mode" name="onboarding_mode"><option value="trial">Prueba gratuita de 30 días</option><option value="administrative" @selected($formState->old('onboarding_mode') === 'administrative')>Acuerdo administrativo especial</option></select>
<div id="administrative-fields" @if($formState->old('onboarding_mode') !== 'administrative') hidden @endif>
<section class="card"><span class="step-kicker">04 · PLAN Y SUSCRIPCIÓN</span><h2>Acuerdo comercial</h2><div class="grid"><div>@include('admin.commercial.plan-select', ['selectorPlans' => $plans, 'selectorName' => 'subscription[plan_id]', 'selectorTitle' => 'Plan del acuerdo administrativo', 'selectedPlanId' => $formState->old('subscription.plan_id', '')])@fieldError('subscription[plan_id]')</div><div><label for="subscription-status">Estado inicial *</label><select id="subscription-status" name="subscription[status]" required @fieldAttributes('subscription[status]', true)><option value="active" @selected($formState->hasOld('subscription[status]') ? (string) $formState->old('subscription[status]') === (string) ('active') : (false))>Activa</option><option value="trial"  @selected($formState->hasOld('subscription[status]') ? (string) $formState->old('subscription[status]') === (string) ('trial') : ($formState->old('subscription.status')==='trial'))>Prueba</option></select>@fieldError('subscription[status]')</div><div><label for="subscription-start">Fecha de inicio *</label><input id="subscription-start" type="date" name="subscription[starts_at]" value="{{ $formState->old('subscription.starts_at', now(config('acerca.timezone'))->toDateString()) }}" required @fieldAttributes('subscription[starts_at]', true)>@fieldError('subscription[starts_at]')</div><div><label for="subscription-renewal">Próxima renovación</label><input id="subscription-renewal" type="date" name="subscription[renews_at]" value="{{ $formState->old('subscription.renews_at') }}" @fieldAttributes('subscription[renews_at]', true)>@fieldError('subscription[renews_at]')</div></div><p class="muted">El importe y periodo se toman del plan. Revisa las fechas acordadas: la renovación no es automática. <a href="{{ route('admin.plans.index') }}" target="_blank" rel="noopener">Administrar planes</a>.</p></section>
<section class="card"><span class="step-kicker">05 · COBRO OPCIONAL</span><h2>Primer cargo</h2><x-admin.switch :required="true" :form-state="$formState" name="charge[enabled]" label="¿Registrar una obligación de pago?" :checked="$formState->old('charge.enabled')=='1'" id="charge-enabled" on="Sí, crear el primer cargo" off="No crear cargo por ahora" /><div class="grid"><div><label for="charge-amount">Importe MXN</label><input id="charge-amount" name="charge[amount]" data-required-when="charge[enabled]" type="number" step="0.01" min="0.01" value="{{ $formState->old('charge.amount') }}" @fieldAttributes('charge[amount]', true)>@fieldError('charge[amount]')</div><div><label for="charge-due">Vencimiento</label><input id="charge-due" name="charge[due_date]" data-required-when="charge[enabled]" type="date" value="{{ $formState->old('charge.due_date') }}" @fieldAttributes('charge[due_date]', true)>@fieldError('charge[due_date]')</div><div><label for="charge-concept">Concepto</label><input id="charge-concept" name="charge[concept]" data-required-when="charge[enabled]" value="{{ $formState->old('charge.concept') }}" maxlength="255" @fieldAttributes('charge[concept]', true)>@fieldError('charge[concept]')</div></div><p class="muted">Esto registra un cargo pendiente. El pago se registra después, desde el detalle del cliente.</p></section>
</div></details>
<script>
(() => { const mode = document.getElementById('onboarding-mode'); const fields = document.getElementById('administrative-fields');
 const update = () => { const special = mode.value === 'administrative'; const trial = document.getElementById('trial-fields'); trial.hidden = special; trial.querySelector('select').disabled = special; fields.hidden = !special; fields.querySelectorAll('input,select,textarea').forEach(control => { control.disabled = !special; }); };
 mode.addEventListener('change', update); update(); })();
</script>
@endif
<div class="card"><h2>Revisa y crea el acceso</h2><p>Al guardar obtendrás un enlace de activación para compartir por tu canal habitual. Si el correo está habilitado, también se enviará la invitación. El enlace manual seguirá disponible.</p><div class="actions"><button type="submit">Crear cliente y preparar acceso</button><a class="btn btn-secondary" href="{{ route('admin.clients.index') }}">Cancelar</a></div></div>
</form>
<script>
(() => {
    const checkbox = document.getElementById('use-business-email');
    const businessEmail = document.getElementById('org-email');
    const accessEmail = document.getElementById('user-email');
    const fields = document.getElementById('access-email-fields');
    const help = document.getElementById('business-email-help');
    const businessLabel = document.querySelector('label[for="org-email"]');
    let alternativeInitialized = !checkbox.checked || accessEmail.value !== '';
    const update = () => {
        const same = checkbox.checked;
        if (!same && !alternativeInitialized) {
            accessEmail.value = businessEmail.value;
            alternativeInitialized = true;
        }
        fields.hidden = same;
        help.hidden = !same;
        accessEmail.disabled = same;
        accessEmail.required = !same;
        businessEmail.required = same;
        businessLabel.textContent = 'Correo del negocio' + (same ? ' *' : '');
    };
    checkbox.addEventListener('change', update);
    update();
})();
</script>
@endsection
