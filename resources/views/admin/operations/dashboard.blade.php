@extends('layouts.admin')
@section('title','Operación ACERCA')
@section('subtitle','Clientes, cobranza y atención diaria')
@section('content')
@php($financial = $operations['financial'])
<div class="page-intro"><div><h2>Qué necesita atención hoy</h2><p>Información global del equipo ACERCA · {{ now(config('acerca.timezone'))->format('d/m/Y') }}</p></div><a class="btn" href="{{ route('admin.clients.create') }}">Crear cliente</a></div>
<section class="card"><div class="section-heading"><h2>Atención requerida</h2><p>Abre una alerta para ver los registros y dar seguimiento.</p></div><div class="ops-alerts">
@foreach([
    [$financial['renewals'],'clientes vencen en 7 días',route('admin.clients.index',['due'=>7,'sort'=>'due'])],
    [$operations['states']->get('expired',0),'clientes vencidos',route('admin.clients.index',['status'=>'expired'])],
    [$financial['overdue_count'],'cargos vencidos',route('admin.billing.index',['status'=>'overdue'])],
    [$operations['inactive'],'clientes sin actividad reciente',route('admin.clients.index',['activity'=>'inactive'])],
    [$operations['pending_activations'],'activaciones no usadas',route('admin.operations.activations')],
    [$operations['followups_due'],'seguimientos para hoy o atrasados',route('admin.operations.followups',['status'=>'due'])]
] as [$count,$label,$href])<a href="{{ $href }}"><strong>{{ $count }}</strong><span>{{ $label }}</span><span><x-admin.icon name="chevron" :size="16" /></span></a>@endforeach
</div></section>
<section class="card"><h2>Organizaciones · Estado comercial</h2><div class="ops-state-grid">@foreach(['active'=>'Activos','trial'=>'Trials','past_due'=>'Renovación vencida','expired'=>'Vencidos','suspended'=>'Suspendidos','cancelled'=>'Cancelados'] as $state=>$label)<a href="{{ route('admin.clients.index',['status'=>$state]) }}"><strong>{{ $operations['states']->get($state,0) }}</strong><span>{{ $label }}</span></a>@endforeach</div><p class="muted">Estado efectivo de la suscripción. {{ $financial['active_clients'] }} negocios habilitados para operar.</p></section>
<div class="section-heading"><h2>Cobranza</h2><a href="{{ route('admin.billing.index') }}">Ver resumen financiero</a></div><div class="stats-grid">
<x-admin.stat label="Cobrado este mes" :value="\App\Services\Money::format($financial['income'])" icon="wallet" />
<x-admin.stat label="Saldo pendiente" :value="\App\Services\Money::format($financial['balance'])" icon="wallet" />
<x-admin.stat label="Saldo vencido" :value="\App\Services\Money::format($financial['overdue'])" icon="wallet" />
<x-admin.stat label="Cargos con saldo" :value="$financial['pending_count']" icon="wallet" />
</div>
<section class="card"><h2>Operación reciente</h2><div class="ops-state-grid">
<a href="{{ route('admin.appointments.index') }}"><strong>{{ $counts['appointments_today'] }}</strong><span>Citas de hoy</span></a>
<a href="{{ route('admin.appointments.index') }}"><strong>{{ $operations['upcoming_appointments'] }}</strong><span>Citas en 7 días</span></a>
<a href="{{ route('admin.leads.index') }}"><strong>{{ $operations['new_leads'] }}</strong><span>Leads nuevos por atender</span></a>
<a href="{{ route('admin.leads.index') }}"><strong>{{ $operations['recent_leads'] }}</strong><span>Leads de 30 días</span></a>
<a href="{{ route('admin.smart-links.index') }}"><strong>{{ $operations['smart_links'] }}</strong><span>Smart Links activos</span></a>
<div><strong>{{ $operations['visits']->visits }}</strong><span>Visitas registradas · 30 días</span></div>
<div><strong>{{ $operations['visits']->nfc }}</strong><span>NFC · 30 días</span></div><div><strong>{{ $operations['visits']->qr }}</strong><span>QR · 30 días</span></div>
</div></section>
<div class="ops-columns"><section class="card"><h2>Vencen pronto</h2><div class="ops-actions">@foreach([7,15,30] as $days)<a class="btn btn-secondary" href="{{ route('admin.clients.index',['due'=>$days,'sort'=>'due']) }}">{{ $days }} días</a>@endforeach</div>
@forelse($operations['due_clients'] as $client)<div class="ops-row"><strong>{{ $client->name }}</strong><p>{{ $client->currentSubscription?->plan->name }} · {{ \Carbon\CarbonImmutable::parse($client->due_at)->setTimezone(config('acerca.timezone'))->format('d/m/Y') }}</p><a href="{{ route('admin.organizations.show',$client) }}">Ver cliente</a></div>@empty<p class="muted">No hay clientes que venzan en los próximos 7 días.</p>@endforelse</section>
<section class="card"><h2>Seguimientos para hoy</h2>@forelse($operations['followups'] as $followup)<div class="ops-row"><strong>{{ $followup->organization->name }}</strong><p>{{ $followup->note }}</p><small>{{ $followup->due_date->format('d/m/Y') }}</small><a href="{{ route('admin.organizations.show',[$followup->organization_id,'section'=>'followup']) }}#client-followups">Ver cliente</a></div>@empty<p class="muted">No hay seguimientos pendientes para hoy.</p>@endforelse<a href="{{ route('admin.operations.followups') }}">Ver todos los seguimientos</a></section></div>
@endsection
