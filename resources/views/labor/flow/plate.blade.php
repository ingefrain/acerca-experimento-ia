@extends('layouts.employee')
@section('title','Punto de checado')
@section('content')
<section class="card"><h1>{{ $center->name }}</h1><p>Punto: {{ $point->name }}</p><p>{{ $center->status==='active'?'Centro activo':'Centro cerrado: solicita revisión al responsable.' }}</p><p>Este QR identifica el lugar. Abrirlo no registra asistencia ni concede autorización.</p><div class="flow-plate-qr"><img src="{{ route('labor.plate.qr',$plate->public_id) }}" alt="QR de este punto de checado" width="260" height="260" style="max-width:100%;height:auto"><p><a href="{{ route('labor.flow.mark.show',[$org,$plate->public_id]) }}">Continuar a checar</a></p><p><a href="{{ route('labor.flow.binding',$org) }}">Vincular este navegador</a></p></div></section>
@endsection
