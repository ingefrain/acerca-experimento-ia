@extends('layouts.employee')
@section('title','Mis avisos laborales')
@section('content')
<link rel="stylesheet" href="{{ asset('assets/employee/flow.css') }}">
<section class="card"><h1>Mis avisos laborales</h1><p>Recibir un aviso no significa aceptar jornadas ni renunciar a derechos. Un recibo pendiente no bloquea tu checado.</p>
@forelse($notices as $v)<article><h2>{{ $v->title }}</h2><p>Versión {{ $v->version }} · Vigencia {{ $v->effective_at }}</p><p>{{ in_array($v->id,$received) ? 'Recibido' : 'Recepción pendiente' }}</p><a href="{{ route('labor.flow.notice',[$org,$v->id]) }}">Leer versión y consultar recibo</a></article>@empty<p>No hay avisos publicados para tus relaciones. Solicita al responsable que configure y publique el aviso de cada patronal.</p>@endforelse
{{ $notices->links() }}</section>
@endsection
