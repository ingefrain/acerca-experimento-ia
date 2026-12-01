<nav class="actions agenda-module-nav" aria-label="Agenda">
@foreach(['index' => 'Citas', 'calendar' => 'Calendario', 'setup' => 'Configuración'] as $route => $label)
<a class="btn {{ request()->routeIs('admin.appointments.'.$route) ? '' : 'btn-secondary' }}" href="{{ route('admin.appointments.'.$route, request()->filled('organization_id') ? ['organization_id' => request('organization_id')] : []) }}" @if(request()->routeIs('admin.appointments.'.$route)) aria-current="page" @endif>{{ $label }}</a>
@endforeach
@can('operate')
@php($qrOrganization = auth()->user()->is_super_admin ? ($organization ?? ($organizations ?? collect())->firstWhere('id', (int) request('organization_id'))) : app(\App\Tenancy\OrganizationContext::class)->organization)
@if($qrOrganization && \Illuminate\Support\Facades\Gate::allows('view', $qrOrganization) && app(\App\Services\SubscriptionStatusService::class)->canAcceptBookings($qrOrganization))
<x-admin.public-link-actions :url="route('booking.show', $qrOrganization->slug)" :qr-url="route('admin.appointments.public-qr', ['organization_id' => $qrOrganization->id])" :name="'Agenda · '.$qrOrganization->name" label="reservas" :actions="['qr']" />
@endif
@endcan
</nav>
