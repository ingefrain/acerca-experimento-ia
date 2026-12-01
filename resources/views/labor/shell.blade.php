@extends('layouts.labor-admin')
@section('title','Control de asistencia')


@push('scripts')<script src="{{ asset('assets/employee/labor-form.js') }}" defer></script>@endpush
@section('labor-content')
<div class="labor-page">
@if($errors->any())<div class="labor-error" role="alert"><strong>El cambio no se completó</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif

@yield('labor')
</div>
@endsection
