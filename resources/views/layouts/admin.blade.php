<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Administración') · ACERCA</title>
    <link rel="icon" href="{{ asset('assets/brand/favicon.ico') }}" type="image/x-icon">
    <link rel="stylesheet" href="{{ asset('assets/admin/admin.css') }}?v={{ filemtime(public_path('assets/admin/admin.css')) }}">
    <link rel="stylesheet" href="{{ asset('assets/admin/pagination.css') }}?v={{ filemtime(public_path('assets/admin/pagination.css')) }}">
    <link rel="stylesheet" href="{{ asset('assets/admin/agenda.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/admin/saas.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/admin/onboarding.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/admin/operations.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/admin/polish.css') }}">
<link rel="stylesheet" href="{{ asset('assets/forms/forms.css') }}?v={{ filemtime(public_path('assets/forms/forms.css')) }}">
<link rel="stylesheet" href="{{ asset('assets/legal/legal.css') }}">
<link rel="stylesheet" href="{{ asset('assets/admin/setup.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/admin/navigation.css') }}?v={{ filemtime(public_path('assets/admin/navigation.css')) }}">
    @yield('styles')
    @stack('public-link-styles')
</head>
<body class="@yield('body-class')">
@auth
<a class="skip-link" href="#main-content">Saltar al contenido</a>
<div class="app-shell">
    <div class="drawer-overlay" data-drawer-close></div>
    <aside class="sidebar" id="admin-sidebar" aria-label="Navegación administrativa">
        <a class="sidebar-brand" href="{{ route('admin.dashboard') }}"><img src="{{ asset('assets/brand/logo-acerca.png') }}" alt="ACERCA"></a>
        <p class="nav-label">
            @if(auth()->user()->is_super_admin || auth()->user()->isCommercialExecutive())
                ACERCA · Interno ·
                <span class="admin-build-marker"><span class="admin-build-dot" style="background-color: {{ config('acerca.admin_build_marker.color') }}" aria-hidden="true"></span>{{ config('acerca.admin_build_marker.color') }} {{ config('acerca.admin_build_marker.emoji') }}</span>
            @else
                Portal cliente
            @endif
        </p>
        @include('admin.partials.navigation')
        <div class="sidebar-bottom"><form method="POST" action="{{ route('logout') }}">
@formStart(hash('sha256', (route('logout')).'|resources/views/layouts/admin.blade.php:0'))
@csrf<button class="side-link logout-button" type="submit"><x-admin.icon name="logout" /> Salir</button></form></div>
    </aside>
    <div class="app-main">
        <header class="topbar">
            <div class="topbar-left"><button type="button" class="menu-toggle" data-menu-toggle aria-label="Abrir menú" aria-controls="admin-sidebar" aria-expanded="false"><x-admin.icon name="menu" :size="22" /></button>@hasSection('content-page-heading')@else<div><h1>@yield('title', 'Administración')</h1><p class="topbar-subtitle">@yield('subtitle', 'Panel administrativo de ACERCA')</p></div>@endif</div>
            @can('commercial-action', 'admin.operations.search')
            <form class="header-search" role="search" method="GET" action="{{ route('admin.operations.search') }}">
                <label class="sr-only" for="header-search">Buscar en ACERCA</label>
                <input type="search" id="header-search" name="q" placeholder="Clientes, enlaces, contactos…" minlength="2" maxlength="120" required value="{{ request()->routeIs('admin.operations.search') && is_string(request('q')) ? request('q') : '' }}">
                <button type="submit" aria-label="Buscar en ACERCA"><x-admin.icon name="search" /></button>
            </form>
            @endcan
            @include('admin.partials.profile-menu')
        </header>
        <main class="content" id="main-content" tabindex="-1">
            @if($historicalReadOnly ?? false)<x-admin.alert variant="warning">Información histórica: sólo consulta. Para realizar nuevas operaciones, habilita la solución desde <a href="{{ route('admin.subscription') }}">Mi plan</a>.</x-admin.alert>@endif
            @php
                $localLaborContext = request()->routeIs('labor.*','admin.labor.*','admin.employee-access.*','admin.home','admin.dashboard','dashboard') && \App\Attendance\LocalAcceptance::contextEnabled(auth()->user(),(int)(request()->route('org') ?? session('organization_id')));
            @endphp
            @if($localLaborContext)<x-admin.alert variant="info">Evaluación local habilitada. Las funciones laborales autorizadas no requieren suscripción comercial.</x-admin.alert>@endif
            @if(!$localLaborContext && !request()->routeIs('admin.employee-access.*','admin.labor.*') && !auth()->user()->is_super_admin && ($activeOrganization = app(\App\Tenancy\OrganizationContext::class)->organization))
            @if($commercialMessage = app(\App\Services\SubscriptionStatusService::class)->message($activeOrganization))<x-admin.alert variant="warning">{{ $commercialMessage }} <a href="{{ route('admin.subscription') }}">Mi suscripción</a></x-admin.alert>@endif
            @endif
            @php($laborAdminUx=request()->routeIs('admin.labor.*','admin.employee-access.*','labor.acceptance*','labor.navigation*')||str_contains($__env->yieldContent('body-class'),'labor-admin-context'))
            @if($laborAdminUx)<x-labor.notifications />@endif
            @foreach(['success','error','warning','info'] as $variant)@if(session($variant)&&!($laborAdminUx&&$variant==='success'))<x-admin.alert :variant="$variant">{{ session($variant) }}</x-admin.alert>@endif @endforeach
            @if(session('status')&&!$laborAdminUx)<x-admin.alert variant="success">{{ session('status') }}</x-admin.alert>@endif
            @if($errors->any())<x-admin.alert variant="error">Revisa los campos marcados antes de guardar.</x-admin.alert>@endif
            @include('admin.onboarding.activation-notice')
            @can('internal')
            @if(request()->routeIs('admin.legal.*','admin.privacy-management.*','admin.organization-privacy.*','admin.members.*','admin.operations.activations'))
            <nav class="company-return" aria-label="Contexto administrativo"><a href="{{ route('admin.settings') }}">← Volver a Empresa</a></nav>
            @endif
            @endcan
            @yield('content')
        </main>
    </div>
    <nav class="bottom-nav {{ (auth()->user()->is_super_admin || auth()->user()->isCommercialExecutive()) ? '' : 'client-bottom-nav' }}" aria-label="Navegación móvil">
        <a href="{{ route('admin.dashboard') }}" class="@if(request()->routeIs('admin.dashboard')) active @endif" @if(request()->routeIs('admin.dashboard')) aria-current="page" @endif><x-admin.icon name="home" />Inicio</a>
        @can('commercial-action', 'admin.clients.index')
        <a href="{{ route('admin.clients.index') }}" class="@if(request()->routeIs('admin.clients.*','admin.organizations.*')) active @endif" @if(request()->routeIs('admin.clients.*','admin.organizations.*')) aria-current="page" @endif><x-admin.icon name="building" />Clientes</a>
        <a href="{{ route('admin.billing.index') }}" class="@if(request()->routeIs('admin.billing.*')) active @endif" @if(request()->routeIs('admin.billing.*')) aria-current="page" @endif><x-admin.icon name="wallet" />Cobranza</a>
        <a href="{{ route('admin.operations.followups') }}" class="@if(request()->routeIs('admin.operations.followups')) active @endif" @if(request()->routeIs('admin.operations.followups')) aria-current="page" @endif><x-admin.icon name="calendar" />Seguimientos</a>
        @else
        @can('contracted-module', 'smart-links')
        <a href="{{ route('admin.smart-links.index') }}" class="@if(request()->routeIs('admin.smart-links.*')) active @endif" @if(request()->routeIs('admin.smart-links.*')) aria-current="page" @endif><x-admin.icon name="link" />Links</a>
        @endcan
        @can('contracted-module', 'microsites')
        <a href="{{ route('admin.microsites.index') }}" class="@if(request()->routeIs('admin.microsites.*')) active @endif" @if(request()->routeIs('admin.microsites.*')) aria-current="page" @endif><x-admin.icon name="globe" />Micrositios</a>
        @endcan
        @can('contracted-module', 'menus')
        <a href="{{ route('admin.menus.index') }}" class="@if(request()->routeIs('admin.menus.*')) active @endif" @if(request()->routeIs('admin.menus.*')) aria-current="page" @endif><x-admin.icon name="menu" />Menús</a>
        @endcan
        @endcan
        @php($bottomRoutes = (auth()->user()->is_super_admin || auth()->user()->isCommercialExecutive()) ? ['admin.dashboard', 'admin.clients.*', 'admin.organizations.*', 'admin.billing.*', 'admin.operations.followups'] : ['admin.dashboard', 'admin.smart-links.*', 'admin.microsites.*', 'admin.menus.*'])
        <button type="button" class="@if(!request()->routeIs(...$bottomRoutes)) active @endif" data-menu-toggle aria-label="Más opciones" aria-controls="admin-sidebar" aria-expanded="false"><x-admin.icon name="more" />Más</button>
    </nav>
</div>
@else
<main class="login-shell"><div class="login-panel"><img class="login-logo" src="{{ asset('assets/brand/logo-acerca.png') }}" alt="ACERCA"><h1>@yield('title', 'Iniciar sesión')</h1>@foreach(['success','error','warning','info'] as $variant)@if(session($variant))<x-admin.alert :variant="$variant">{{ session($variant) }}</x-admin.alert>@endif @endforeach
@if(session('status'))<x-admin.alert variant="success">{{ session('status') }}</x-admin.alert>@endif @if($errors->any())<x-admin.alert variant="error">Revisa tus datos para iniciar sesión.</x-admin.alert>@endif @yield('content')</div></main>
@endauth
<div id="copy-feedback" class="copy-feedback" role="status" aria-live="polite" aria-atomic="true"></div>
<script src="{{ asset('assets/admin/admin.js') }}" defer></script>
<script src="{{ asset('assets/forms/forms.js') }}?v={{ filemtime(public_path('assets/forms/forms.js')) }}" defer></script>
@if($laborAdminUx??false)<link rel="stylesheet" href="{{ asset('assets/employee/admin-ux.css') }}"><script src="{{ asset('assets/employee/admin-ux.js') }}?v={{ filemtime(public_path('assets/employee/admin-ux.js')) }}" defer></script>@endif
@stack('scripts')
@if(request()->routeIs('labor.*','admin.labor.*','admin.employee-access.*','identity.*','employee.*'))<script src="{{ asset('assets/employee/navigation-guard.js') }}" defer></script>@endif
</body>
</html>
