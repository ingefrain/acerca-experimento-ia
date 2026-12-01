@php
    $profileUser = auth()->user();
    $profileContext = app(\App\Tenancy\OrganizationContext::class);
    $profileOrganization = $profileContext->organization;
    $laborContext = trim($__env->yieldContent('body-class')) === 'labor-management labor-admin-context';
    if ($laborContext && ($org??$organization->id??0)) $profileOrganization = \App\Models\Organization::withoutGlobalScope('tenant')->find($org??$organization->id);
    $profileRole = $profileUser->isCommercialExecutive() ? 'Ejecutivo comercial' : ($profileUser->is_super_admin ? 'Equipo interno ACERCA' : (\App\Http\Controllers\Admin\MemberController::ROLES[$profileContext->role] ?? (($laborContext || request()->routeIs('labor.navigation*')) ? 'Facultades laborales expresas' : 'Sin permiso')));
    if ($laborContext && !$profileUser->is_super_admin && !$profileUser->isCommercialExecutive()) $profileRole = 'Facultades laborales expresas';
    $canSwitchCompany = !$profileUser->is_super_admin && !$profileUser->isCommercialExecutive() && $profileUser->organizations()->withoutGlobalScope('tenant')->wherePivot('is_active', true)->limit(2)->get(['organizations.id'])->count() > 1;
@endphp
<details class="profile-menu" data-action-menu>
    <summary class="topbar-user" aria-label="Abrir menú de perfil" aria-expanded="false">
        <span class="profile-context">
            <span class="profile-name">{{ $profileUser->name }}</span>
            @if($profileOrganization)<strong>{{ $profileOrganization->name }}</strong>@endif
            <small>{{ $profileRole }}</small>
        </span>
        <span class="user-avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr($profileUser->name, 0, 1)) }}</span>
        <span class="profile-chevron" aria-hidden="true">⌄</span>
    </summary>
    <nav class="action-menu-content profile-menu-content" aria-label="Opciones de perfil">
        <a href="{{ route('admin.account') }}">Mi cuenta</a>
        @if(app(\App\Attendance\EmployeeAccess::class)->hasAccess($profileUser))
            <a href="{{ route('employee.home') }}">Mi espacio laboral</a>
        @endif
        @if(app(\App\Attendance\EmployeeAccess::class)->canManage($profileUser, $profileOrganization))
            <a href="{{ route('admin.employee-access.index') }}">Accesos laborales</a>
        @endif
        @if($profileOrganization)
            @can('manageUsers', $profileOrganization)
                <a href="{{ route('admin.members.index', $profileOrganization) }}">Usuarios y acceso</a>
            @endcan
        @endif
        @if($canSwitchCompany)<a href="{{ route('admin.account') }}#change-company">Cambiar empresa</a>@endif
        <hr>
        <form method="POST" action="{{ route('logout') }}">@csrf<button type="submit">Cerrar sesión</button></form>
    </nav>
</details>
