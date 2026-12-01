@php($version = $plan->billingVersions->where('provider', 'mercadopago')->where('provider_environment', config('mercadopago.environment'))->where('provider_account_id', config('mercadopago.account_id'))->where('is_active', true)->first())
<p class="plan-sync-status"><span class="badge">{{ $version ? 'Sincronizado · v'.$version->version : 'Sin sincronizar' }}</span> <small class="muted">{{ config('mercadopago.environment') }}</small>
@if($version) · Referencia …{{ substr($version->provider_plan_id, -6) }} · {{ $version->amount }} {{ $version->currency }}
@if($version->amount !== $plan->price || $version->billing_interval !== $plan->billing_interval)<br>Hay cambios pendientes de sincronizar.@endif
@endif</p>
<form method="POST" action="{{ route('admin.mercadopago.plans.sync', $plan) }}">
@formStart(hash('sha256', (route('admin.mercadopago.plans.sync', $plan)).'|resources/views/admin/saas/plans.blade.php:1'))

@csrf
<input type="hidden" name="trial" value="0"><label><input type="checkbox" name="trial" value="1" @checked($formState->old('trial', $version?->trial_days)) @fieldAttributes('trial', false)>@fieldError('trial') Incluir {{ config('mercadopago.trial_days') }} días de prueba</label>
<button class="btn-secondary" type="submit">Sincronizar con Mercado Pago</button></form>
