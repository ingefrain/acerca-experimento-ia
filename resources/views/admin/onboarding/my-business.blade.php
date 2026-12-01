@extends('layouts.admin')
@section('title', 'Mi negocio')
@section('subtitle', 'Información que identifica a tu negocio')
@section('content')
<div class="page-intro"><div><h2>{{ $organization->name }}</h2><p>Actualiza los datos de contacto de tu negocio.</p></div><a class="btn btn-secondary" href="{{ route('admin.subscription') }}">Mi plan</a></div>
@include('admin.agenda.errors')
@can('contracted-module', 'appointments')
@if(app(\App\Services\SubscriptionStatusService::class)->canAcceptBookings($organization))
<div class="card"><h2>Dirección pública de reservas</h2><p class="public-url"><a href="{{ route('booking.show', $organization->slug) }}" target="_blank" rel="noopener noreferrer">{{ route('booking.show', $organization->slug) }}</a></p><x-admin.public-link-actions :url="route('booking.show', $organization->slug)" :qr-url="route('admin.appointments.public-qr', ['organization_id' => $organization->id])" :name="'Agenda · '.$organization->name" /><p class="muted">Esta dirección puede estar vinculada a tus códigos QR y dispositivos NFC. Si necesitas cambiarla, contacta a ACERCA.</p></div>
@endif
@endcan
@can('update',$organization)
<form class="card" method="POST" action="{{ route('admin.my-business.update') }}">
@formStart(hash('sha256', (route('admin.my-business.update')).'|resources/views/admin/onboarding/my-business.blade.php:0'))
<p class="form-required-note">* Campos obligatorios. Los demás son opcionales.</p>
@csrf @method('PUT')
<div class="grid">
@foreach(['name'=>'Nombre del negocio','business_type'=>'Tipo de negocio','contact_name'=>'Persona de contacto','phone'=>'Teléfono','email'=>'Correo'] as $key=>$label)
<div><label for="business-{{ $key }}">{{ $label }}{{ $key === 'name' ? ' *' : '' }}</label><input id="business-{{ $key }}" name="{{ $key }}" type="{{ $key==='email' ? 'email' : ($key==='phone' ? 'tel' : 'text') }}" value="{{ $formState->old($key,$organization->$key) }}" maxlength="255" @required($key === 'name') @fieldAttributes(($key), true)>@fieldError(($key))</div>
@endforeach
</div><label for="business-address">Dirección</label><textarea id="business-address" name="address" maxlength="2000" @fieldAttributes('address', true)>{{ $formState->old('address',$organization->address) }}</textarea>@fieldError('address')<p><button type="submit">Guardar datos del negocio</button></p>
</form>
@else
<div class="card"><dl>@foreach(['name'=>'Nombre','business_type'=>'Tipo de negocio','contact_name'=>'Contacto','phone'=>'Teléfono','email'=>'Correo','address'=>'Dirección'] as $key=>$label)<dt>{{ $label }}</dt><dd>{{ $organization->$key ?: '—' }}</dd>@endforeach</dl><p class="muted">Tienes acceso de consulta a estos datos.</p></div>
@endcan
@endsection
