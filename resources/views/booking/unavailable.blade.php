@extends('booking.layout')
@section('booking-content')
<h1>Reservas no disponibles</h1><div class="booking-card"><p>{{ !empty($configurationUnavailable) ? 'La agenda de este negocio no está disponible actualmente.' : 'Por el momento este negocio no recibe nuevas reservas en línea. Comunícate directamente con el negocio.' }}</p></div>
@endsection
