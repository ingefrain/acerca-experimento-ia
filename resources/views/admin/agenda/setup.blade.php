@extends('layouts.admin')
@section('title', 'Agenda')
@section('subtitle', 'Configuración de servicios, profesionales y horarios')
@section('content')
<link rel="stylesheet" href="{{ asset('assets/admin/agenda-setup.css').'?v='.filemtime(public_path('assets/admin/agenda-setup.css')) }}">
@include('admin.agenda.navigation')
@if(auth()->user()->is_super_admin)
<div class="page-intro agenda-setup-intro">
<form class="agenda-organization-selector agenda-inline-control" method="GET" action="{{ route('admin.appointments.setup') }}">
<label class="agenda-control-field" for="agenda-organization">Organización *<select id="agenda-organization" name="organization_id" required><option value="">Selecciona una organización</option>@foreach($organizations as $option)<option value="{{ $option->id }}" @selected($organization?->id === $option->id)>{{ $option->name }}</option>@endforeach</select></label><button type="submit">Seleccionar organización</button>
</form>
</div>
@endif
@include('admin.agenda.errors')
@if($organization && $agenda)
<div class="agenda-configuration" data-agenda-setup data-context="{{ $organization->id }}-{{ $staff?->id }}-{{ $branchId }}" data-section="{{ old('setup_section', request('section', '')) }}">
@include('admin.agenda.setup-assistant')
<nav class="actions agenda-section-nav" aria-label="Configurar agenda"><a href="#services">Servicios</a><a href="#professionals">Profesional</a><a href="#hours">Horario semanal</a><a href="#availability">Estado y disponibilidad</a></nav>
<section class="card" id="services"><h2><span class="agenda-step-number" aria-hidden="true">1</span>¿Qué servicios ofreces?</h2>
@forelse($services as $service)<div class="agenda-service">
<div class="agenda-resource-heading">
@can('operate')
@include('admin.agenda.setup-toggle', ['kind'=>'services', 'record'=>$service, 'section'=>'services'])
@endcan
<div><strong>{{ $service->name }}</strong><span class="muted"> · {{ $service->duration_minutes }} min</span>@cannot('operate')<span class="muted"> · {{ $service->is_active ? 'Activo' : 'Inactivo' }}</span>@endcannot<p class="muted">{{ $service->staffMembers->pluck('name')->join(', ') ?: 'Sin profesionales asignados' }}</p></div>
@can('operate')<button type="button" class="btn agenda-edit-button" data-open-editor="service-{{ $service->id }}" aria-haspopup="dialog" aria-controls="service-{{ $service->id }}">Editar</button>@endcan
</div>
@can('operate')
@include('admin.agenda.setup-resource-dialog', ['kind'=>'services', 'record'=>$service, 'section'=>'services', 'options'=>$staffMembers, 'editorId'=>'service-'.$service->id])
@endcan
</div>@empty<p>Añade los servicios que tus clientes podrán reservar.</p>@endforelse
@can('operate')
<button type="button" class="btn agenda-add-button" data-open-editor="new-service" aria-haspopup="dialog" aria-controls="new-service">+ Añadir servicio</button>
@include('admin.agenda.setup-resource-dialog', ['kind'=>'services', 'record'=>new \App\Models\Service, 'section'=>'services', 'options'=>$staffMembers, 'editorId'=>'new-service'])
@endcan
</section>
<section class="card" id="professionals"><h2><span class="agenda-step-number" aria-hidden="true">2</span>¿Quién atiende estos servicios?</h2>
@include('admin.agenda.staff-capacity')
<form method="GET" action="{{ route('admin.appointments.setup') }}" class="agenda-selector agenda-inline-control"><input type="hidden" name="organization_id" value="{{ $organization->id }}"><input type="hidden" name="section" value="professionals"><input type="hidden" name="branch_id" value="{{ $branchId }}"><input type="hidden" name="switch_staff" value="1"><label>Profesional <select name="staff_member_id" @disabled($staffMembers->isEmpty())>@foreach($staffMembers as $option)<option value="{{ $option->id }}" @selected($staff?->id === $option->id)>{{ $option->name }}{{ $option->is_active ? '' : ' · Inactivo' }}</option>@endforeach</select></label><button type="submit" class="btn btn-secondary" @disabled($staffMembers->isEmpty())>Seleccionar</button></form>
@if($staff)
<div class="agenda-resource-heading">
@can('operate')
@include('admin.agenda.setup-toggle', ['kind'=>'staff', 'record'=>$staff, 'section'=>'professionals'])
@endcan
<div class="agenda-professional-summary"><strong>{{ $staff->name }}</strong><p class="muted">@cannot('operate'){{ $staff->is_active ? 'Activo' : 'Inactivo' }} · @endcannot{{ $staff->branch?->name ?? 'General de la organización' }}</p><p><strong>Servicios:</strong> {{ $staff->services->pluck('name')->join(', ') ?: 'Ninguno asignado' }}</p></div>
@can('operate')<button type="button" class="btn agenda-edit-button" data-open-editor="staff-editor" aria-haspopup="dialog" aria-controls="staff-editor">Editar</button>@endcan
</div>
@can('operate')
<a class="agenda-assign-link" href="#staff-editor" data-open-editor="staff-editor" data-focus-assignments>Asignar servicios</a>
@include('admin.agenda.setup-resource-dialog', ['kind'=>'staff', 'record'=>$staff, 'section'=>'professionals', 'options'=>$services, 'editorId'=>'staff-editor'])
@endcan
@else<p>Añade un profesional y marca los servicios que atiende.</p>@endif
@can('operate')
<button type="button" class="btn btn-secondary agenda-add-button" data-open-editor="new-staff" aria-haspopup="dialog" aria-controls="new-staff">+ Añadir profesional</button>
@include('admin.agenda.setup-resource-dialog', ['kind'=>'staff', 'record'=>new \App\Models\StaffMember, 'section'=>'professionals', 'options'=>$services, 'editorId'=>'new-staff'])
@endcan
</section>
<section class="card" id="hours"><h2><span class="agenda-step-number" aria-hidden="true">3</span>¿Cuándo trabaja?</h2>
@if($staff)<p>Horario de <strong>{{ $staff->name }}</strong> · Hora de Ciudad de México.</p>
<form method="GET" action="{{ route('admin.appointments.setup') }}" class="agenda-selector agenda-inline-control"><input type="hidden" name="organization_id" value="{{ $organization->id }}"><input type="hidden" name="staff_member_id" value="{{ $staff->id }}"><input type="hidden" name="section" value="hours">@php($scheduleBranches = ($staff->branch_id ? [] : ['' => 'General (todas las sucursales)']) + $branches->filter(fn ($branch) => !$staff->branch_id || $staff->branch_id === $branch->id)->pluck('name', 'id')->all())
@include('admin.agenda.setup-branch', ['branchLabel' => 'Sucursal del horario', 'branchOptions' => $scheduleBranches, 'branchValue' => $branchId])
@if(count($scheduleBranches) > 1)<button type="submit" class="btn btn-secondary">Ver semana</button>@endif
</form>
@include('admin.agenda.setup-week')
@else<p>Selecciona o añade un profesional para configurar su semana.</p>@endif
</section>
<section class="card" id="availability"><h2><span class="agenda-step-number" aria-hidden="true">4</span>¿Ya puedes recibir citas?</h2>@include('admin.agenda.setup-status')
<h3>Comprobar disponibilidad</h3>
@if($agenda['ready'] && $staff)
<form method="GET" action="{{ route('admin.appointments.setup') }}#availability" class="agenda-preview agenda-inline-control"><input type="hidden" name="organization_id" value="{{ $organization->id }}"><input type="hidden" name="staff_member_id" value="{{ $staff->id }}"><input type="hidden" name="branch_id" value="{{ $branchId }}"><input type="hidden" name="section" value="availability">
<label>Servicio * <select name="preview_service_id" required><option value="">Selecciona</option>@foreach($staff->services->where('is_active', true) as $service)<option value="{{ $service->id }}" @selected(request('preview_service_id') == $service->id)>{{ $service->name }} · {{ $service->duration_minutes }} min</option>@endforeach</select></label><label>Fecha * <input type="date" name="preview_date" value="{{ request('preview_date', app(\App\Services\AppointmentAvailabilityService::class)->now()->toDateString()) }}" required></label><button type="submit">Comprobar fecha</button></form>
@if($previewError)<p role="alert">{{ $previewError }}</p>@elseif($previewSlots !== null)<div role="status">@if(count($previewSlots))<p>Disponibilidad comprobada para {{ request('preview_date') }}.</p><div class="agenda-slots">@foreach($previewSlots as $slot)<span>{{ $slot }}</span>@endforeach</div>@else<p>No hay horarios libres para esta fecha. Puede deberse al día de atención, la anticipación mínima, reservas existentes o bloqueos. Prueba otra fecha; esto no implica que la configuración esté incompleta.</p>@endif</div>@endif
@else<p class="muted">Disponible cuando termines la configuración.</p>
@endif
<div class="form-actions agenda-public-actions"><a class="btn btn-secondary" href="{{ route('booking.show', $organization->slug) }}" target="_blank" rel="noopener">Probar agenda pública</a><x-admin.public-link-actions :url="route('booking.show', $organization->slug)" :qr-url="route('admin.appointments.public-qr', ['organization_id' => $organization->id])" :name="'Agenda · '.$organization->name" /></div><p class="muted">Abrir la agenda no marca una prueba manual como completada.</p>
<details id="confirmations"><summary>Confirmaciones</summary>
<p class="muted">El cliente deberá abrir un enlace enviado a su correo antes de considerar verificada la reserva. La aceptación del negocio se gestiona por separado. Aplica a nuevas reservas públicas.</p>
@can('operate')
<form method="POST" action="{{ route('admin.appointments.confirmation-settings') }}">@csrf @method('PUT')
<input type="hidden" name="organization_id" value="{{ $organization->id }}">
<x-admin.switch name="requires_customer_confirmation" id="agenda-customer-confirmation" label="Requerir confirmación del cliente por correo" :checked="(bool) old('requires_customer_confirmation', $organization->requires_customer_confirmation)" on="Obligatoria" off="No requerida" />
<button type="submit" class="btn btn-secondary">Guardar confirmaciones</button>
</form>
@else<p>{{ $organization->requires_customer_confirmation ? 'Confirmación por correo obligatoria.' : 'Confirmación por correo no requerida.' }}</p>@endcan
</details>
</section></div>
<script src="{{ asset('assets/admin/agenda-setup.js').'?v='.filemtime(public_path('assets/admin/agenda-setup.js')) }}" defer></script>
<script src="{{ asset('assets/admin/agenda-state-switch.js').'?v='.filemtime(public_path('assets/admin/agenda-state-switch.js')) }}" defer></script>
@endif
@endsection
