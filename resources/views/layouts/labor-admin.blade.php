@extends('layouts.admin')
@section('body-class','labor-management labor-admin-context')
@section('subtitle','Control de asistencia · Gestión laboral')
@section('styles')
<link rel="stylesheet" href="{{ asset('assets/employee/labor.css') }}"><link rel="stylesheet" href="{{ asset('assets/employee/controls.css') }}"><link rel="stylesheet" href="{{ asset('assets/employee/administration.css') }}?v={{ filemtime(public_path('assets/employee/administration.css')) }}"><link rel="stylesheet" href="{{ asset('assets/employee/configuration.css') }}">
@endsection
@push('scripts')<script src="{{ asset('assets/employee/management-navigation.js') }}" defer></script>@endpush
@section('content')
@php($laborOrg=(int)($org??$organization->id??0))
<div class="labor-page" data-labor-management>
@if($laborOrg)<p class="labor-context">{{ $organization->name ?? \App\Models\Organization::withoutGlobalScope('tenant')->whereKey($laborOrg)->value('name') }} · Gestión laboral</p>@include('labor.partials.navigation',['org'=>$laborOrg])@endif
@yield('labor-content')
</div>
@endsection
