@extends('layouts.employee')
@section('title','Aviso laboral')
@section('content')
<link rel="stylesheet" href="{{ asset('assets/employee/flow.css') }}">
<section class="card"><a href="{{ route('labor.flow.notices',$org) }}">Volver a mis avisos</a><h1>{{ $v->title }}</h1><p>Versión {{ $v->version }} · Publicación {{ $v->published_at }} · Vigencia {{ $v->effective_at }}</p>
<div class="legal-formatted">{!! $v->content_html !!}</div>
@if($receipt)<p role="status">Recibido el {{ $receipt->received_at }}. Este recibo corresponde a tu asociación y esta versión exacta.</p>
@else<form class="flow-actions" method="POST" action="{{ route('labor.flow.receive',[$org,$v->id]) }}">@csrf<input type="hidden" name="content_hash" value="{{ $v->content_hash }}"><label><input type="checkbox" name="confirm" value="1" required> Confirmo que recibí esta versión del aviso.</label><button>Registrar mi recepción</button></form>@endif
<p>Esta recepción no es conformidad con jornadas ni aceptación contractual.</p><details><summary>⚙ Datos del comprobante</summary><p class="flow-hash">SHA-256 {{ $v->content_hash }}</p></details></section>
@endsection
