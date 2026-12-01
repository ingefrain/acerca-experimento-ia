@extends('layouts.employee')
@section('title',$title)
@section('content')
<section class="card"><p class="employee-eyebrow">ENTREGA SUPERVISADA</p><h1>{{ $title }}</h1><p>Entrega este QR únicamente a la persona comprobada. Es temporal, individual y de un solo uso.</p><img class="identity-qr" src="{{ $qr }}" width="280" height="280" alt="QR temporal de {{ mb_strtolower($title) }}"><p class="identity-token-link"><a href="{{ $url }}">Abrir enlace temporal</a></p><p>La persona establece sus credenciales por sí misma. Abrir el enlace no completa la operación.</p><a href="{{ $organization ? route('admin.employee-access.invitations') : route('identity.reviews') }}">Volver a la gestión</a></section>
@endsection
