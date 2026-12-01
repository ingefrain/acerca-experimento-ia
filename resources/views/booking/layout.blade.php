@extends('layouts.public', ['seoTitle' => 'Reservar en '.$organization->name.' | ACERCA', 'seoDescription' => 'Elige tu servicio, profesional y horario en '.$organization->name.'.'])
@section('styles')<link rel="stylesheet" href="{{ asset('assets/booking/booking.css') }}">@endsection
@section('content')
<div class="booking-shell"><header class="booking-header"><a href="{{ route('landing') }}"><img src="{{ asset('assets/brand/logo-acerca.png') }}" alt="ACERCA" width="132"></a><span>Reserva en línea</span></header>
<main id="booking-content"><p class="booking-eyebrow">{{ $organization->name }}</p>@yield('booking-content')</main>
<footer>Horarios de Ciudad de México · ACERCA<br><span>Más cerca de lo que importa</span></footer></div>

@endsection
