<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="referrer" content="{{ request()->routeIs('labor.flow.*','labor.plate*','labor.schedules.*','labor.journeys.*','labor.incidents.*') ? 'same-origin' : 'no-referrer' }}">
    <title>@yield('title', 'Mi espacio laboral') · ACERCA</title>
    <link rel="icon" href="{{ asset('assets/brand/favicon.ico') }}">
    <link rel="stylesheet" href="{{ asset('assets/admin/admin.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/forms/forms.css') }}?v={{ filemtime(public_path('assets/forms/forms.css')) }}">
    <link rel="stylesheet" href="{{ asset('assets/employee/portal.css') }}">
<link rel="stylesheet" href="{{ asset('assets/employee/controls.css') }}"><link rel="stylesheet" href="{{ asset('assets/employee/administration.css') }}?v={{ filemtime(public_path('assets/employee/administration.css')) }}"></head>
<body class="employee-app @yield('body-class')">
@php($brand = app(\App\Identity\EmployeePortalBranding::class)->for($organization ?? ($grant->organization ?? null)))
<a class="skip-link" href="#employee-content">Saltar al contenido</a>
<header class="employee-header">
    <a href="{{ route('employee.home') }}" aria-label="ACERCA · Mi espacio laboral"><img src="{{ asset('assets/brand/logo-acerca.png') }}" alt="ACERCA" width="132"></a>
    <div class="employee-account">@auth<span>{{ auth()->user()->name }}</span><form method="POST" action="{{ route('logout') }}">@csrf<button type="submit" class="btn btn-secondary">Cerrar sesión</button></form>@else<a href="{{ route('login') }}">Iniciar sesión</a>@endauth</div>
    <details class="employee-mobile-menu" id="employee-mobile-menu">
        <summary aria-label="Menú personal" aria-controls="employee-mobile-links">
            <svg class="employee-menu-open-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 6h16M4 12h16M4 18h16"/></svg>
            <svg class="employee-menu-close-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18"/></svg>
        </summary>
        <nav id="employee-mobile-links" aria-label="Menú personal móvil">
            @auth
            <a href="{{ route('employee.home') }}" @if(request()->routeIs('employee.home')) aria-current="page" @endif><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4 21v-2a8 8 0 0 1 16 0v2"/></svg><span>Mi perfil</span></a>
            <a href="{{ route('employee.organizations') }}" @if(request()->routeIs('employee.organizations')) aria-current="page" @endif><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 21V3h12v18M16 10h4v11M8 7h4M8 11h4M8 15h4M2 21h20"/></svg><span>Mis organizaciones</span></a>
            @if(\App\Attendance\LaborPolicy::enabled())<a href="{{ route('employee.labor') }}" @if(request()->routeIs('employee.labor')) aria-current="page" @endif><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 3h12l4 4v14H4zM16 3v5h4M8 12h8M8 16h6"/></svg><span>Mi expediente</span></a>@endif
            @if(\App\Identity\IdentitySupport::enabled())<a href="{{ route('identity.account') }}" @if(request()->routeIs('identity.account')) aria-current="page" @endif><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="5" y="10" width="14" height="11" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3M12 14v3"/></svg><span>Mi cuenta</span></a>@endif
            @if(app(\App\Attendance\EmployeeAccess::class)->hasAdministration(auth()->user()))<a href="{{ route(auth()->user()->isCommercialExecutive() ? 'admin.clients.index' : 'admin.home') }}"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 3h7v7H3zM14 3h7v7h-7zM3 14h7v7H3zM14 14h7v7h-7z"/></svg><span>Panel de gestión</span></a>@endif
            @if(\App\Attendance\LaborNavigation::destinations(auth()->user()))<a href="{{ route('labor.navigation') }}"><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="7" width="18" height="14" rx="2"/><path d="M8 7V3h8v4M3 12h18M10 12v3h4v-3"/></svg><span>Gestión laboral</span></a>@endif
            <form method="POST" action="{{ route('logout') }}">@csrf<button type="submit"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M10 4H4v16h6M9 12h12m-5-5 5 5-5 5"/></svg><span>Cerrar sesión</span></button></form>
            @else
            <a href="{{ route('login') }}"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M14 4h6v16h-6M3 12h12m-5-5 5 5-5 5"/></svg><span>Iniciar sesión</span></a>
            @endauth
        </nav>
    </details>
</header>
<div class="employee-shell">
    <nav class="employee-nav" aria-label="Espacio personal">
        @auth
        <a href="{{ route('employee.home') }}" @if(request()->routeIs('employee.home')) aria-current="page" @endif>Mi perfil</a>
        <a href="{{ route('employee.organizations') }}" @if(request()->routeIs('employee.organizations')) aria-current="page" @endif>Mis organizaciones</a>
        @if(\App\Attendance\LaborPolicy::enabled())<a href="{{ route('employee.labor') }}">Mi expediente</a>@endif
        @if(app(\App\Attendance\EmployeeAccess::class)->hasAdministration(auth()->user()))
            <a class="employee-admin-link" href="{{ route(auth()->user()->isCommercialExecutive() ? 'admin.clients.index' : 'admin.home') }}">Panel de gestión <span aria-hidden="true">↗</span></a>
        @endif
        @if(\App\Identity\IdentitySupport::enabled())<a href="{{ route('identity.account') }}">Mi cuenta</a>@endif
        @if(\App\Attendance\LaborNavigation::destinations(auth()->user()))<a href="{{ route('labor.navigation') }}">Gestión laboral</a>@endif
        @endauth
    </nav>
    <main id="employee-content" tabindex="-1">
        @if(($organization ?? ($grant->organization ?? null)) && \App\Identity\IdentitySupport::enabled())<div class="identity-brand" style="--identity-color:{{ $brand['color'] }};--identity-ink:{{ $brand['ink'] }}">@if($brand['logo'])<img src="{{ $brand['logo'] }}" alt="Logo de {{ $brand['name'] }}">@endif<span>{{ $brand['name'] }}</span></div>@endif
        @if(session('status'))<div class="employee-message" role="status">{{ session('status') }}</div>@endif
        @if($errors->any())<div class="employee-errors" role="alert"><strong>Revisa el formulario</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
        <div class="labor-admin-workspace">
<div class="labor-admin-content">@yield('content')</div>
        </div>
    </main>
    <footer class="employee-footer">ACERCA · Tu espacio personal</footer>
</div>
<script>
(() => {
    const menu = document.getElementById('employee-mobile-menu');
    const toggle = menu.querySelector('summary');
    const close = (restoreFocus = false) => { menu.open = false; if (restoreFocus) toggle.focus(); };
    menu.addEventListener('keydown', event => {
        if (event.key === 'Escape' && menu.open) { event.preventDefault(); close(true); }
    });
    document.addEventListener('click', event => {
        if (menu.open && !menu.contains(event.target)) close(menu.contains(document.activeElement));
    });
    menu.querySelectorAll('a').forEach(link => link.addEventListener('click', () => close()));
    const mobile = matchMedia('(max-width: 767px)');
    mobile.addEventListener('change', () => close());
    window.addEventListener('pageshow', () => close());
})();
</script>
@if(request()->routeIs('labor.*','admin.labor.*','admin.employee-access.*','identity.*','employee.*'))<script src="{{ asset('assets/employee/navigation-guard.js') }}" defer></script>@endif
</body>
</html>
