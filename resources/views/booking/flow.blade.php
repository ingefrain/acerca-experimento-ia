@extends('booking.layout')
@section('booking-content')
@php
    $titles = [1 => 'Elige tu servicio', 2 => 'Fecha y hora', 3 => 'Elige a tu profesional', 4 => 'Tus datos'];
    $base = ['organizationSlug' => $organization->slug];
@endphp
<p class="booking-progress">Paso {{ $step }} de 5</p><h1>{{ $titles[$step] }}</h1>
@include('booking.steps', ['currentStep' => $step])
@if(session('booking_availability_message'))<div class="booking-error" role="alert">{{ session('booking_availability_message') }}</div>@endif
@if($errors->any())<div class="booking-error" role="alert"><ul>@foreach($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul></div>@endif
@if($step > 1)<aside class="booking-summary"><strong>{{ $service->name }}</strong> · {{ $service->duration_minutes }} min @if($staff)<br>{{ $staff->name }}@endif<br><span data-summary-date>@if(!empty($selection['date'])){{ \Carbon\CarbonImmutable::parse($selection['date'])->format('d/m/Y') }}@endif</span> <span data-summary-time>{{ $selection['time'] ?? ($step === 2 ? ($slots[0] ?? '') : '') }}</span>@if($branchId)<br><small>{{ $branches->firstWhere('id', $branchId)->name }}</small>@endif<div class="booking-change-links"><a href="{{ route('booking.show', $base + ['branch_id' => $branchId]) }}">Cambiar servicio</a>@if($staff && $professionals->count() > 1)<a href="{{ route('booking.show', $base + ['branch_id' => $branchId, 'service_id' => $service->id, 'date' => $selection['date'], 'time' => $selection['time'], 'choose_staff' => 1]) }}">Cambiar profesional</a>@endif<a href="{{ route('booking.show', $base + ['branch_id' => $branchId, 'service_id' => $service->id, 'date' => $selection['date'] ?? null]) }}">Cambiar horario</a></div></aside>@endif
@if($step === 1)
    @if($branches->count() > 1)
    <form method="GET" action="{{ route('booking.show', $organization->slug) }}" class="booking-card"><label for="branch">Sucursal</label><select name="branch_id" id="branch" required><option value="">Selecciona una sucursal</option>@foreach($branches as $branch)<option value="{{ $branch->id }}" @selected($branchId === $branch->id)>{{ $branch->name }}</option>@endforeach</select><button type="submit" class="booking-secondary">Ver servicios de esta sucursal</button></form>
    @elseif($branches->count() === 1)<p class="booking-muted">Sucursal {{ $branches->first()->name }}</p>@endif
    @if($branches->count() <= 1 || $branchId)
    <div class="booking-choices">@forelse($services as $option)<a class="booking-choice" href="{{ route('booking.show', $base + ['branch_id' => $branchId, 'service_id' => $option->id]) }}"><strong>{{ $option->name }}</strong><span>{{ $option->description }}</span><small>{{ $option->duration_minutes }} minutos @if($option->price !== null) · ${{ number_format((float) $option->price, 2) }} MXN @endif</small><b aria-hidden="true">→</b></a>@empty<div class="booking-empty">Este negocio aún no tiene servicios disponibles.</div>@endforelse</div>
    @endif
@elseif($step === 3)
    <div class="booking-choices">@forelse($professionals as $option)<a class="booking-choice" href="{{ route('booking.show', $base + ['branch_id' => $branchId, 'service_id' => $service->id, 'staff_member_id' => $option->id, 'date' => $selection['date'], 'time' => $selection['time']]) }}"><strong>{{ $option->name }}</strong><span>{{ $option->bio }}</span><b aria-hidden="true">→</b></a>@empty<div class="booking-empty">No hay profesionales disponibles para este servicio. <a href="{{ route('booking.show', $base + ['branch_id' => $branchId]) }}">Elige otro servicio.</a></div>@endforelse</div>
@elseif($step === 2)
    <form method="GET" action="{{ route('booking.show', $organization->slug) }}" class="booking-card" data-booking-slots data-url="{{ route('booking.slots', $organization->slug) }}">
    @foreach(['branch_id', 'service_id'] as $field)<input type="hidden" name="{{ $field }}" value="{{ $selection[$field] ?? '' }}">@endforeach
    <div class="booking-datetime">
        <div><label for="date">Fecha de la cita</label><input id="date" type="date" name="date" min="{{ $today }}" max="{{ $lastDate }}" value="{{ $selection['date'] }}" required><p class="booking-muted">Puedes reservar hasta {{ config('acerca.booking_horizon_days') }} días adelante, con al menos {{ config('acerca.minimum_booking_notice_minutes') }} minutos de anticipación.</p></div>
        <div data-slot-region><div data-slot-control @if(!$slots) hidden @endif><label for="time">Horario disponible</label><select id="time" name="time" required @disabled(!$slots)>@foreach($slots as $time)<option value="{{ $time }}">{{ $time }}</option>@endforeach</select><p class="booking-muted">{{ $service->duration_minutes }} minutos</p></div><p role="status" aria-live="polite" data-slot-message>{{ $slots ? '' : 'No hay horarios disponibles para esta fecha. Prueba seleccionando otro día.' }}</p><button type="button" class="booking-secondary" data-slot-retry hidden>Reintentar</button></div>
    </div>
    <button type="submit" data-slot-continue @disabled(!$slots)>Continuar</button>
    <noscript><p>Activa JavaScript para actualizar los horarios al cambiar la fecha.</p><button type="submit" name="refresh" value="1" formnovalidate>Consultar otra fecha</button></noscript>
    </form>
    <script src="{{ asset('assets/booking/booking.js') }}" defer></script>
@else
    <form method="POST" action="{{ route('booking.review', $organization->slug) }}" class="booking-card">
@formStart('booking-'.$organization->id)
<p class="form-required-note">* Campos obligatorios. Los demás son opcionales.</p>
@csrf
    @foreach($selection as $field => $value)<input type="hidden" name="{{ $field }}" value="{{ $value }}">@endforeach
    <label for="customer-name">Nombre completo *</label><input id="customer-name" name="customer_name" autocomplete="name" maxlength="255" value="{{ $formState->old('customer_name') }}" required @fieldAttributes('customer_name', true)>@fieldError('customer_name')
    <label for="customer-phone">Teléfono *</label><input id="customer-phone" name="customer_phone" autocomplete="tel" maxlength="40" value="{{ $formState->old('customer_phone') }}" required type="tel" @fieldAttributes('customer_phone', true)>@fieldError('customer_phone')
    <label for="customer-email">{{ $organization->requires_customer_confirmation ? 'Email *' : 'Email (opcional)' }}</label><input id="customer-email" name="customer_email" type="email" autocomplete="email" maxlength="255" value="{{ $formState->old('customer_email') }}" @required($organization->requires_customer_confirmation) @fieldAttributes('customer_email', true)>@fieldError('customer_email')
    @if($organization->requires_customer_confirmation)<p class="booking-muted">Recibirás un enlace para verificar tu reserva antes de la hora de la cita.</p>@endif
    <p class="booking-muted">Estos datos se compartirán con {{ $organization->name }} para gestionar tu cita.</p><button type="submit">Revisar reserva</button><x-privacy-notice :organization="$organization" />
</form>
@endif
@endsection
