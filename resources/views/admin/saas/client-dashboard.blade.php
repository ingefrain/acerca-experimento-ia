<link rel="stylesheet" href="{{ asset('assets/admin/client-readiness.css') }}?v={{ filemtime(public_path('assets/admin/client-readiness.css')) }}">
@if(isset($loyaltyQuickAccess))
<a class="card client-loyalty-shortcut" href="{{ route('admin.loyalty.index', ['organization_id' => $organization->id]) }}" aria-label="Fidelización: {{ $loyaltyQuickAccess }} solicitudes pendientes">
    <span><strong>Fidelización</strong><small>Visitas y vinculaciones pendientes · Abrir Fidelización →</small></span>
    <span class="client-loyalty-count {{ $loyaltyQuickAccess === 0 ? 'is-zero' : '' }}">{{ $loyaltyQuickAccess }}</span>
</a>
@endif
<div class="client-overview">
<header class="page-intro"><div><p>Hola, {{ auth()->user()->name }}</p><h2>{{ $organization->name }}</h2><p class="muted">Tu negocio en ACERCA. Aquí tienes un resumen de tu actividad.</p></div><div class="client-plan-access"><x-admin.subscription-status :status="app(\App\Services\SubscriptionStatusService::class)->status($organization)" /><a class="btn btn-secondary" href="{{ route('admin.subscription') }}">Mi plan</a></div></header>
<div class="client-summary {{ $agenda ? 'with-agenda' : '' }}">
@include('admin.saas.dashboard-financial')
@if($agenda)
<section class="card"><h2>Citas de hoy</h2><strong class="client-big-number">{{ $agenda['todayCount'] }}</strong><p class="muted">Sin incluir canceladas</p><a class="btn btn-secondary" href="{{ route('admin.dashboard', ['month'=>$agenda['today']->format('Y-m'),'day'=>$agenda['today']->toDateString()]) }}#day-appointments">Ver agenda de hoy →</a></section>
<section class="card"><h2>Próxima cita</h2>@if($next=$agenda['upcoming']->first())<strong class="client-next-time">{{ $next->starts_at->setTimezone(config('acerca.timezone'))->format('d/m · H:i') }}</strong><p><strong>{{ $next->customer_name }}</strong><br>{{ $next->service?->name }}</p><span class="client-status {{ $next->status }}">{{ \App\Models\Appointment::STATUSES[$next->status] }}</span><p><a href="{{ route('admin.appointments.show',$next) }}">Ver detalles →</a></p>@else<p>No tienes próximas citas pendientes o confirmadas.</p>@endif</section>
@endif
</div>
@if($agenda)@include('admin.saas.dashboard-calendar')@endif
<div class="client-lower"><section class="card"><h2>Acciones rápidas</h2><nav class="client-actions" aria-label="Acciones rápidas">
@if($agenda)<a href="{{ route('admin.appointments.index') }}">Ver agenda</a>@can('operate')<x-admin.public-link-actions :url="route('booking.show', $organization->slug)" :qr-url="route('admin.appointments.public-qr', ['organization_id' => $organization->id])" :name="'Agenda · '.$organization->name" label="reservas" :actions="['qr']" qr-label="Compartir agenda / QR" />@endcan @endif
@can('contracted-module','smart-links')<a href="{{ route('admin.smart-links.index') }}">Smart Links · {{ $smartLinkCount }} activos</a>@endcan
@can('contracted-module','loyalty')<a href="{{ route('admin.loyalty.index') }}">Fidelización</a>@endcan
@can('contracted-module','microsites')<a href="{{ route('admin.microsites.index') }}">Micrositios</a>@endcan
@can('contracted-module','menus')<a href="{{ route('admin.menus.index') }}">Menús</a>@endcan
</nav></section>
<x-admin.client-readiness :readiness="$readiness" compact /></div>
@can('contracted-module','leads')<section class="card"><div class="section-heading"><h2>Contactos por atender</h2><a href="{{ route('admin.leads.index') }}">Ver leads</a></div>@forelse($recentLeads as $lead)<a class="attention-row" href="{{ route('admin.leads.show',$lead) }}">{{ $lead->name }} <span>{{ $lead->created_at->setTimezone(config('acerca.timezone'))->format('d/m/Y') }}</span></a>@empty<p>No hay contactos nuevos por atender.</p>@endforelse</section>@endcan
</div>
