@php
    $companyContext = request()->routeIs('admin.settings', 'admin.legal.*', 'admin.privacy-management.*', 'admin.organization-privacy.*', 'admin.members.*', 'admin.operations.activations');
    $context = app(\App\Tenancy\OrganizationContext::class);
    $activeOrganization = $context->organization;
    $laborContext = trim($__env->yieldContent('body-class')) === 'labor-management labor-admin-context';
    $canLabor = $laborContext || \App\Attendance\LaborNavigation::visible(auth()->user(), $activeOrganization);
    $canOperate = auth()->user()->is_super_admin || ($activeOrganization && app(\App\Services\SubscriptionStatusService::class)->status($activeOrganization) !== 'suspended');
@endphp
<nav class="side-nav" aria-label="Secciones principales">
    <section class="nav-principal" aria-label="Principal">
        <p class="nav-label">Principal</p>
        <x-admin.nav-link :href="route('admin.dashboard')" :active="request()->routeIs('admin.dashboard')" icon="home">Dashboard</x-admin.nav-link>
        @if(auth()->user()->isCommercialExecutive())
        <x-admin.nav-link :href="route('admin.cards.index')" :active="request()->routeIs('admin.cards.*')" icon="card">Tarjetas</x-admin.nav-link>
        @endif
        @can('commercial-action', 'admin.clients.index')
            <x-admin.nav-link :href="route('admin.clients.index')" :active="request()->routeIs('admin.clients.*','admin.organizations.*','admin.operations.followups')" icon="building">Clientes</x-admin.nav-link>
            <x-admin.nav-link :href="route('admin.billing.index')" :active="request()->routeIs('admin.billing.*','admin.mercadopago.*')" icon="wallet">Cobranza</x-admin.nav-link>
            @can('internal')<x-admin.nav-link :href="route('admin.plans.index')" :active="request()->routeIs('admin.plans.*')" icon="menu">Planes</x-admin.nav-link>@endcan
        @else
            @if($activeOrganization)
                @if($canOperate)<x-admin.nav-link :href="route('admin.my-business.show')" :active="request()->routeIs('admin.my-business.*')" icon="building">Mi negocio</x-admin.nav-link>@endif
                <x-admin.nav-link :href="route('admin.subscription')" :active="request()->routeIs('admin.subscription')" icon="wallet">Mi plan</x-admin.nav-link>
            @endif
        @endcan
    </section>

    @if($canLabor || auth()->user()->is_super_admin || ($canOperate && collect(array_keys(\App\Services\ContractedModules::SOLUTIONS))->contains(fn ($module) => \Illuminate\Support\Facades\Gate::allows('contracted-module', $module))))
    <x-admin.nav-group label="Operación" :open="(!auth()->user()->is_super_admin && !auth()->user()->isCommercialExecutive()) || request()->routeIs('admin.cards.*','admin.smart-links.*','admin.microsites.*','admin.menus.*','admin.leads.*','admin.appointments.*','admin.services.*','admin.staff.*','admin.loyalty.*','admin.labor.*','admin.employee-access.*','labor.navigation*','labor.acceptance*')">
        @can('contracted-module', 'appointments')
        <x-admin.nav-link :href="route('admin.appointments.index', request()->filled('organization_id') ? ['organization_id' => request('organization_id')] : [])" :active="request()->routeIs('admin.appointments.*','admin.services.*','admin.staff.*')" icon="calendar">Agenda</x-admin.nav-link>
        @endcan
        @if($canLabor)<x-admin.nav-link :href="route('labor.navigation', ['org'=>$org??$organization->id??$activeOrganization?->id])" :active="$laborContext || request()->routeIs('admin.labor.*','admin.employee-access.*','labor.navigation*','labor.acceptance*')" icon="calendar">Control de asistencia</x-admin.nav-link>@endif
        @if(\Illuminate\Support\Facades\Route::has('admin.loyalty.index'))
        @can('contracted-module', 'loyalty')
        <x-admin.nav-link :href="route('admin.loyalty.index')" :active="request()->routeIs('admin.loyalty.*')" icon="card">Fidelización</x-admin.nav-link>
        @endcan
        @endif
        @foreach(['leads'=>['Leads','target'], 'menus'=>['Menús','menu'], 'microsites'=>['Micrositios','globe'], 'smart-links'=>['Smart Links','link']] as $resource=>$item)
            @can('contracted-module', $resource)
            <x-admin.nav-link :href="route('admin.'.$resource.'.index')" :active="request()->routeIs('admin.'.$resource.'.*')" :icon="$item[1]">{{ $item[0] }}</x-admin.nav-link>
            @endcan
        @endforeach
        @if(auth()->user()->is_super_admin)
        <x-admin.nav-link :href="route('admin.cards.index')" :active="request()->routeIs('admin.cards.*')" icon="card">Tarjetas</x-admin.nav-link>
        @endif
    </x-admin.nav-group>
    @endif

    <x-admin.nav-group label="Configuración" :open="auth()->user()->is_super_admin ? ($companyContext || request()->routeIs('admin.activity.*','admin.commercial-solutions.*','admin.account','admin.privacy.*','admin.support.*')) : request()->routeIs('admin.organization-privacy.*','admin.members.*','admin.account','admin.privacy.*','admin.support.*')">
        @can('internal')
            <x-admin.nav-link :href="route('admin.activity.index')" :active="request()->routeIs('admin.activity.*')" icon="users">Actividad del sitio</x-admin.nav-link>
            <x-admin.nav-link :href="route('admin.commercial-solutions.index')" :active="request()->routeIs('admin.commercial-solutions.*')" icon="menu">Soluciones</x-admin.nav-link>
            <x-admin.nav-link :href="route('admin.settings')" :active="$companyContext" icon="building">Empresa</x-admin.nav-link>
        @else
            @if($activeOrganization)
                @if($canOperate)
                    @can('manageUsers', $activeOrganization)<x-admin.nav-link :href="route('admin.members.index', $activeOrganization)" :active="request()->routeIs('admin.members.*')" icon="users">Usuarios y acceso</x-admin.nav-link>@endcan
                @endif
                @if($context->role === 'organization_admin')<x-admin.nav-link :href="route('admin.organization-privacy.index', $activeOrganization)" :active="request()->routeIs('admin.organization-privacy.*')" icon="document">Aviso de privacidad</x-admin.nav-link>@endif
            @endif
        <x-admin.nav-link :href="route('admin.privacy.show')" :active="request()->routeIs('admin.privacy.*')" icon="lock">Privacidad y datos</x-admin.nav-link>
        <x-admin.nav-link :href="route('admin.account')" :active="request()->routeIs('admin.account')" icon="users">Mi cuenta</x-admin.nav-link>
        @endcan
        @can('viewAny', \App\Models\SupportRequest::class)
        <x-admin.nav-link :href="route('admin.support.index', ['origin' => \App\Services\SupportRequests::originForRoute(request()->route()->getName())])" :active="request()->routeIs('admin.support.*')" icon="info">Contacto y soporte</x-admin.nav-link>
        @endcan
    </x-admin.nav-group>
    @if(auth()->user()->is_super_admin)
        <x-admin.nav-link :href="route('admin.account')" :active="request()->routeIs('admin.account','admin.privacy.*')" icon="users">Mi cuenta</x-admin.nav-link>
    @endif
</nav>
