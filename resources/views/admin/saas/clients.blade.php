@extends('layouts.admin')
@section('title','Clientes ACERCA')
@section('subtitle','Estado comercial, actividad y próxima acción')
@section('content')
<link rel="stylesheet" href="{{ asset('assets/admin/clients.css') }}?v={{ filemtime(public_path('assets/admin/clients.css')) }}">
<link rel="stylesheet" href="{{ asset('assets/admin/pagination.css') }}">
<div class="clients-page">
@include('admin.agenda.errors')
<nav class="clients-toolbar" aria-label="Herramientas de clientes">
    <a class="btn btn-secondary" href="{{ route('admin.operations.followups') }}"><x-admin.icon name="calendar" /> Seguimientos</a>
    <a class="btn clients-create" href="{{ route('admin.clients.create') }}">+ Crear cliente</a>
</nav>
<details class="clients-filters">
    <summary><span class="clients-filter-label"><x-admin.icon name="filter" :size="16" /> Filtros</span><span class="clients-result-count">{{ $organizations->total() }} {{ $organizations->total() === 1 ? 'cliente encontrado' : 'clientes encontrados' }}</span>@if(collect(request()->query())->except('page')->filter(fn($v) => filled($v))->isNotEmpty())<span class="badge badge-soon">Filtros aplicados</span>@endif</summary>
    <form method="GET" action="{{ route('admin.clients.index') }}">
<label>Buscar cliente o contacto<input name="q" value="{{ request('q') }}" maxlength="120"></label>
<label>Captador<select name="acquired_by"><option value="">Todos los captadores</option>@foreach($sellers as $seller)<option value="{{ $seller->id }}" @selected((string)request('acquired_by') === (string)$seller->id)>{{ $seller->name }}{{ $seller->is_active ? '' : ' · Desactivado' }}</option>@endforeach</select></label>
<label>Suscripción<select name="status"><option value="">Todos los estados</option>@foreach(\App\Models\Subscription::STATUSES + ['missing'=>'Sin plan','scheduled'=>'Inicio futuro'] as $value=>$label)<option value="{{ $value }}" @selected(request('status')===$value)>{{ $label }}</option>@endforeach</select></label>
<label>Cobranza<select name="billing"><option value="">Todos</option><option value="overdue" @selected(request('billing')==='overdue')>Saldo vencido</option><option value="outstanding" @selected(request('billing')==='outstanding')>Con saldo pendiente</option></select></label>
<label>Actividad<select name="activity"><option value="">Cualquier actividad</option><option value="inactive" @selected(request('activity')==='inactive')>Sin actividad en {{ config('acerca.inactive_client_days') }} días</option><option value="recent" @selected(request('activity')==='recent')>Actividad reciente</option></select></label>
<label>Vencen pronto<select name="due"><option value="">Cualquier fecha</option>@foreach([7,15,30] as $days)<option value="{{ $days }}" @selected(request('due')==$days)>Próximos {{ $days }} días</option>@endforeach</select></label>
<label>Próxima acción<select name="followup"><option value="">Todos</option><option value="due" @selected(request('followup')==='due')>Seguimiento para hoy o atrasado</option></select></label>
<label>Ordenar por<select name="sort">@foreach(['name'=>'Nombre','due'=>'Vencimiento más cercano','balance'=>'Mayor saldo','followup'=>'Próxima acción','activity'=>'Actividad más reciente','status'=>'Estado'] as $value=>$label)<option value="{{ $value }}" @selected(request('sort','name')===$value)>{{ $label }}</option>@endforeach</select></label>
<div class="ops-actions"><button type="submit">Filtrar</button><a class="btn btn-ghost" href="{{ route('admin.clients.index') }}">Limpiar</a></div>
    </form>
</details>
@if($organizations->isNotEmpty())
<div class="clients-table-scroll" role="region" aria-label="Listado de clientes; desplazamiento horizontal disponible" tabindex="0">
<table class="clients-table">
<caption>Clientes: estado comercial, configuración y seguimiento</caption>
<thead><tr>@foreach(['Cliente','Plan / estado','Configuración','Actividad','Próxima acción','Cobranza','Renovación'] as $column)<th scope="col">{{ $column }}@if($column === 'Configuración') <span tabindex="0" class="clients-progress-help" role="img" aria-label="El avance considera los requisitos de configuración de las soluciones contratadas." title="El avance considera los requisitos de configuración de las soluciones contratadas.">ⓘ</span>@endif</th>@endforeach</tr></thead>
<tbody>
@foreach($organizations as $organization)
@php
    $ops = $organization->operations;
    $setup = $progress[$organization->id];
    $contact = collect([$organization->contact_name, $organization->email])->filter(fn($v) => filled($v))->implode(' · ');
    $followup = $organization->next_follow_up_at ? \Carbon\CarbonImmutable::parse($organization->next_follow_up_at, config('acerca.timezone'))->startOfDay() : null;
    $today = now(config('acerca.timezone'))->startOfDay();
    $actionLabel = $followup ? ($followup->lt($today) ? 'Seguimiento atrasado' : ($followup->equalTo($today) ? 'Seguimiento hoy' : 'Seguimiento pendiente')) : ($organization->pending_activations > 0 ? 'Activación pendiente' : 'Sin seguimiento');
    $actionTone = $followup ? ($followup->lt($today) ? 'overdue' : ($followup->equalTo($today) ? 'today' : 'pending')) : ($organization->pending_activations > 0 ? 'pending' : 'none');
    $detail = route('admin.organizations.show', $organization);
@endphp
<tr>
    <td><a class="clients-name" href="{{ $detail }}" title="{{ $organization->name }}">{{ $organization->name }}</a><span class="clients-subline clients-contact" title="{{ $contact ?: 'Sin contacto' }}">{{ $contact ?: 'Sin contacto' }}</span>@if(!$organization->is_active)<span class="clients-subline">Negocio deshabilitado</span>@endif</td>
    <td><span class="clients-plan">{{ $organization->currentSubscription?->plan?->name ?? 'Sin plan' }}</span><x-admin.subscription-status :status="$organization->effective_status" /></td>
    <td><x-admin.client-progress :setup="$setup" :status="$organization->effective_status" :enabled="$organization->is_active" :name="$organization->name" /></td>
    <td title="{{ $ops['activity_label'] }}"><span>{{ $ops['activity'] ? 'Hace '.$ops['age'].' días' : 'Sin uso registrado' }}</span>@if(!$ops['activity'])<span class="clients-subline">Creado hace {{ $ops['age'] }} días</span>@endif</td>
    <td><span class="clients-action clients-action-{{ $actionTone }}">{{ $actionLabel }}</span>@if($followup)<span class="clients-subline clients-date">{{ $followup->format('d/m/Y') }}</span>@endif</td>
    <td><strong class="clients-money">{{ \App\Services\Money::format(\App\Services\Money::cents(number_format((float)$organization->balance_total,2,'.',''))) }}</strong><span class="clients-subline {{ $organization->overdue_total > 0 ? 'clients-overdue' : '' }}">{{ $organization->overdue_total > 0 ? 'Saldo vencido' : ($organization->balance_total > 0 ? 'Saldo pendiente' : 'Al corriente') }}</span></td>
    <td><span class="clients-date">{{ $ops['due']?->setTimezone(config('acerca.timezone'))->format('d/m/Y') ?? 'Sin fecha' }}</span>@if($ops['due'])<span class="clients-subline">{{ $ops['due']->isPast() ? 'Venció hace '.(int)$ops['due']->diffInDays(now()).' días' : 'Renovación' }}</span>@endif</td>
</tr>
@endforeach
</tbody></table>
</div>
{{ $organizations->onEachSide(1)->links('admin.partials.pagination', ['noun' => 'clientes']) }}
@else
<div class="card empty-state">
<h2>{{ request()->except('page') ? (request('status') === 'expired' ? 'No hay clientes vencidos' : 'No hay clientes con estos filtros') : 'Aún no hay clientes.' }}</h2>
<p>{{ request()->except('page') ? 'Ajusta los filtros para consultar otros resultados.' : 'Crea el primer cliente para comenzar.' }}</p>
<a class="btn" href="{{ route('admin.clients.create') }}">+ Crear cliente</a>
</div>
@endif
<p class="clients-footnote">La actividad incluye visitas públicas y cambios operativos; no equivale a un inicio de sesión.</p>
</div>
@endsection
