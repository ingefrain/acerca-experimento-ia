@can('internal')
@if($progress['completed'])<details class="card"><summary>Revisar configuración del cliente</summary>@endif
<section id="client-setup" class="setup-wizard" aria-label="Configuración guiada del cliente">
<h2>Configuración del cliente</h2><p>Módulos configurados según las soluciones contratadas.</p>
@foreach($progress['steps'] as $key=>$step)
<x-admin.setup-step :id="'setup-'.$key" :step="$step" :current="$progress['current']===$key">
@if($key==='business')
<p>{{ $organization->name }} · {{ $organization->contact_name ?: 'Sin contacto' }}</p><p class="url">{{ $organization->phone }} · {{ $organization->email }}</p><p>{{ $organization->address }}</p>
<a class="btn btn-secondary" href="{{ route('admin.organizations.edit',$organization) }}">Editar datos del negocio</a>
@elseif($key==='plan')
@if($subscription=$organization->currentSubscription)
<p><strong>{{ $subscription->plan->name }}</strong> · {{ $subscription->amount }} {{ $subscription->currency }} · {{ \App\Models\Plan::INTERVALS[$subscription->billing_interval] }}</p>
<x-admin.subscription-status :status="app(\App\Services\SubscriptionStatusService::class)->status($organization)" />
<p>Próxima renovación: {{ $subscription->renews_at?->setTimezone(config('acerca.timezone'))->format('d/m/Y') ?? 'Sin fecha' }}</p>
@if($subscription->cancel_at_period_end)<p>Cancelación programada: {{ $subscription->ends_at?->setTimezone(config('acerca.timezone'))->format('d/m/Y') ?? 'Pendiente' }}</p>@endif
@endif
<a href="{{ route('admin.organizations.show',[$organization,'section'=>'subscription']) }}">Administrar suscripción</a>
@elseif($key==='access')
@forelse($organization->users as $member)<p><strong>{{ $member->name }}</strong> · {{ $member->pivot->role==='organization_admin' ? 'Administrador' : 'Usuario' }} · {{ $member->activation_pending ? 'Activación pendiente' : 'Cuenta activada' }}</p>@empty<p>Sin usuarios asociados.</p>@endforelse
<a class="btn btn-secondary" href="{{ route('admin.organizations.show',[$organization,'section'=>'access']) }}">Usuarios, activación y envío de email</a>
@elseif($key==='solutions')
<p>Estas soluciones proceden de la suscripción vigente. La configuración no modifica lo contratado.</p>
@forelse($progress['solution_names'] as $name)<p>{{ $name }}</p>@empty<p>Asigna una suscripción con soluciones para iniciar la configuración.</p>@endforelse
@elseif($key==='configuration')
@forelse($progress['configuration'] as $module=>$checks)
@php($moduleRoute=\App\Services\CommercialCapabilities::ROUTES[$module] ?? null)
@if($moduleRoute)<p><a href="{{ route('admin.'.$moduleRoute.'.index', ['organization_id'=>$organization->id]) }}">Configurar {{ $progress['solution_names'][$module] }}</a></p>@endif
@if($module==='appointments')<p><a class="btn btn-secondary" href="{{ route('admin.appointments.setup',['organization_id'=>$organization->id]) }}">Abrir asistente de Agenda</a> · <a href="{{ route('booking.show',$organization->slug) }}" target="_blank" rel="noopener">Probar agenda pública</a></p>@endif
@empty<p>Asigna primero una suscripción con soluciones.</p>@endforelse
@elseif($key==='verification')
<form method="POST" action="{{ route('admin.clients.setup.verify',$organization) }}">
@formStart('setup-verify-'.$organization->id) @csrf @method('PUT')
@foreach(app(\App\Services\OnboardingProgressService::class)->verificationLabels($organization) as $value=>$label)
<label class="wizard-option"><input name="checks[]" type="checkbox" value="{{ $value }}" @checked(in_array($value,$formState->old('checks',array_keys(app(\App\Services\OnboardingProgressService::class)->verifications($organization)))))> {{ $label }}</label>
@endforeach
@fieldError('checks') @fieldError('checks.*')
<p class="muted">Marca únicamente pruebas que realizaste. Se registra quién las confirmó y cuándo. El sistema comprueba por separado el plan y los recursos configurados.</p>
<button type="submit">Guardar verificación</button></form>
@endif
</x-admin.setup-step>
@endforeach
@error('setup')<p class="field-error">{{ $message }}</p>@enderror
@if(!$progress['completed'])
<form method="POST" action="{{ route('admin.clients.setup.complete',$organization) }}">@csrf
<button type="submit" @disabled(!$progress['ready'])>Finalizar configuración</button>
@if(!$progress['ready'])<p class="muted">Completa los pasos pendientes para finalizar.</p>@endif</form>
@endif
</section>
@if($progress['completed'])</details>@endif
@endcan
