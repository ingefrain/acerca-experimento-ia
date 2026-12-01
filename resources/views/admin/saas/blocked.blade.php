@extends('layouts.admin')
@section('title', 'Acceso suspendido')
@section('content')<div class="card"><h2>Estamos para ayudarte</h2><p>{{ $message }}</p><div class="quick-actions"><a class="btn" href="{{ route('admin.support.index') }}">Contactar a ACERCA</a><a class="btn btn-secondary" href="{{ route('admin.subscription') }}">Ver mi suscripción</a><a class="btn btn-secondary" href="{{ route('admin.account') }}">Cambiar de organización</a></div></div>@endsection
