@extends('layouts.admin')
@section('title','Cobranza ACERCA')
@section('subtitle','Seguimiento mensual · Importes en MXN')
@section('content')
<link rel="stylesheet" href="{{ asset('assets/admin/billing.css') }}?v={{ filemtime(public_path('assets/admin/billing.css')) }}">
<link rel="stylesheet" href="{{ asset('assets/admin/pagination.css') }}">
@php($billingTab = request('tab') === 'payments' ? 'payments' : 'charges')
<div class="billing-page">
@include('admin.agenda.errors')
<div class="stats-grid billing-stats">
<x-admin.stat label="Cobrado este mes" :value="'$'.number_format($metrics['income'] / 100, 2)" icon="wallet" />
<x-admin.stat label="Mes anterior" :value="'$'.number_format($metrics['previous_income'] / 100, 2)" icon="wallet" />
<x-admin.stat label="Emitido este mes" :value="'$'.number_format($metrics['issued'] / 100, 2)" icon="wallet" />
<x-admin.stat label="Saldo pendiente" :value="'$'.number_format($metrics['balance'] / 100, 2)" icon="wallet" />
<x-admin.stat label="Saldo vencido" :value="'$'.number_format($metrics['overdue'] / 100, 2)" icon="wallet" />
<x-admin.stat label="Cargos con saldo" :value="$metrics['pending_count']" icon="wallet" />
</div><p class="ops-meta">Resumen global de cobranza. Cobrado = pagos registrados por fecha de pago. Cargos emitidos excluye cancelados. No representa utilidad ni contabilidad fiscal.</p>
<nav class="billing-tabs" aria-label="Vistas de cobranza">
@foreach(['charges' => 'Cargos', 'payments' => 'Pagos recibidos'] as $key => $label)
<a href="{{ route('admin.billing.index', array_merge(request()->query(), ['tab' => $key])) }}" @if($billingTab === $key) aria-current="page" @endif>{{ $label }}</a>
@endforeach
</nav>
<x-admin.filter-panel :expanded="false" :action="route('admin.billing.index')" :filter-keys="$billingTab === 'charges' ? ['organization_id', 'from', 'to', 'status', 'balance'] : ['organization_id', 'from', 'to']"><input type="hidden" name="tab" value="{{ $billingTab }}">
@if($billingTab === 'payments')
@foreach(['status','balance'] as $filter)@if(request()->filled($filter))<input type="hidden" name="{{ $filter }}" value="{{ request($filter) }}">@endif
@endforeach
@endif
<label>Organización<select name="organization_id"><option value="">Todas</option>@foreach($organizations as $organization)<option value="{{ $organization->id }}" @selected(request('organization_id')==$organization->id)>{{ $organization->name }}</option>@endforeach</select></label>
@if($billingTab === 'charges')<label>Estado del cargo<select name="status"><option value="">Todos</option>@foreach(['pending'=>'Pendientes sin abono, no vencidos','partial'=>'Con abonos parciales','overdue'=>'Vencidos','paid'=>'Pagados','cancelled'=>'Cancelados','upcoming'=>'Por vencer (7 días)'] as $value=>$label)<option value="{{ $value }}" @selected(request('status')===$value)>{{ $label }}</option>@endforeach</select></label>
<label>Saldo<select name="balance"><option value="">Cualquier saldo</option><option value="outstanding" @selected(request('balance')==='outstanding')>Sólo saldo pendiente</option></select></label>
@endif
<label>Desde<input name="from" type="date" value="{{ request('from') }}"></label><label>Hasta<input name="to" type="date" value="{{ request('to') }}"></label><div class="actions"><button type="submit">Filtrar</button><a class="btn btn-ghost" href="{{ route('admin.billing.index', ['tab' => $billingTab]) }}">Limpiar</a></div></x-admin.filter-panel>
<section aria-labelledby="billing-charges-title" @if($billingTab !== 'charges') hidden @endif>
<div class="section-heading"><h2 id="billing-charges-title">Cargos · {{ $charges->total() }}</h2><p>Obligaciones de pago y saldos de los clientes. Fechas por vencimiento; un cargo parcial también puede estar vencido.</p></div>
@if($charges->isNotEmpty())
<div class="billing-table-scroll" role="region" aria-label="Cargos, tabla con desplazamiento horizontal" tabindex="0">
<table class="billing-table billing-charges"><caption>Cargos de clientes</caption><thead><tr>@foreach(['Cliente','Concepto','Importe','Pagado','Condonado','Saldo','Vencimiento','Estado'] as $column)<th scope="col">{{ $column }}</th>@endforeach</tr></thead><tbody>
@foreach($charges as $charge)
@php($chargeState = $charge->displayStatus())
<tr>
<td><a class="billing-row-link" href="{{ route('admin.organizations.show',[$charge->organization_id,'section'=>'billing']) }}#client-charges" aria-label="Cobranza de {{ $charge->organization->name }}: {{ $charge->concept }}">{{ $charge->organization->name }}</a></td>
<td>{{ $charge->concept }}</td>
<td class="billing-money">{{ '$'.number_format((\App\Services\Money::cents($charge->amount)) / 100, 2).' '.$charge->currency }}</td>
<td><span class="billing-money">{{ '$'.number_format(($charge->paidCents()) / 100, 2).' '.$charge->currency }}</span>@if($charge->last_payment_at)<small>Último pago <span class="billing-date">{{ \Carbon\CarbonImmutable::parse($charge->last_payment_at)->setTimezone(config('acerca.timezone'))->format('d/m/Y') }}</span></small>@endif</td>
<td><span class="billing-money">{{ '$'.number_format(($charge->adjustedCents()) / 100, 2).' '.$charge->currency }}</span>@if($charge->adjustedCents() > 0)<small>Condonación · sin ingreso</small>@endif</td>
<td><strong class="billing-money billing-balance {{ $chargeState === 'overdue' ? 'billing-overdue' : '' }}">{{ '$'.number_format(($charge->balanceCents()) / 100, 2).' '.$charge->currency }}</strong></td>
<td><span class="billing-date {{ $chargeState === 'overdue' ? 'billing-overdue' : '' }}">{{ $charge->due_date->format('d/m/Y') }}</span>@if($chargeState === 'overdue')<small class="billing-overdue">Vencido hace {{ (int) $charge->due_date->diffInDays(now(config('acerca.timezone'))->startOfDay()) }} días</small>@endif</td>
<td><x-admin.charge-status :status="$chargeState" /></td>
</tr>
@endforeach
</tbody></table></div>
{{ $charges->appends(['tab' => 'charges'])->onEachSide(1)->links('admin.partials.pagination', ['noun' => 'cargos']) }}
@else
<div class="billing-empty"><h3>Sin cargos con estos filtros.</h3><p>Puedes crear cargos desde el detalle del cliente.</p></div>
@endif
</section>
<section aria-labelledby="billing-payments-title" @if($billingTab !== 'payments') hidden @endif>
<div class="section-heading"><h2 id="billing-payments-title">Pagos recibidos · {{ $payments->total() }}</h2><p>Movimientos registrados aplicados a cargos. Fechas por pago; estado y saldo sólo filtran Cargos.</p></div>
@if($payments->isNotEmpty())
<div class="billing-table-scroll" role="region" aria-label="Pagos recibidos, tabla con desplazamiento horizontal" tabindex="0">
<table class="billing-table billing-payments"><caption>Pagos recibidos de clientes</caption><thead><tr>@foreach(['Fecha','Cliente','Concepto del pago','Método','Referencia','Importe'] as $column)<th scope="col">{{ $column }}</th>@endforeach</tr></thead><tbody>
@foreach($payments as $payment)
<tr>
<td class="billing-date">{{ $payment->paid_at->setTimezone(config('acerca.timezone'))->format('d/m/Y') }}</td>
<td><a class="billing-row-link" href="{{ route('admin.organizations.show',[$payment->organization_id,'section'=>'billing']) }}#client-payments" aria-label="Pagos de {{ $payment->organization->name }}: {{ $payment->concept }}" title="{{ $payment->reference ? 'Referencia: '.$payment->reference : 'Ver pagos del cliente' }}">{{ $payment->organization->name }}</a></td>
<td>{{ $payment->concept }}</td>
<td>{{ \App\Models\Payment::METHODS[$payment->payment_method] ?? ($payment->payment_method ?: 'Sin método') }}</td>
<td><span class="billing-reference" title="{{ $payment->reference }}">{{ $payment->reference ?: 'Sin referencia' }}</span></td>
<td class="billing-money"><strong>{{ '$'.number_format((\App\Services\Money::cents($payment->amount)) / 100, 2).' '.$payment->currency }}</strong></td>
</tr>
@endforeach
</tbody></table></div>
{{ $payments->appends(['tab' => 'payments'])->onEachSide(1)->links('admin.partials.pagination', ['noun' => 'pagos']) }}
@else
<div class="billing-empty"><h3>Sin pagos en este periodo.</h3><p>Los pagos registrados aparecerán aquí.</p></div>
@endif
</section>
</div>
@endsection
