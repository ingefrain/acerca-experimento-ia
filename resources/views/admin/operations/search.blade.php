@extends('layouts.admin')
@section('title','Búsqueda global')
@section('subtitle','Sólo equipo interno ACERCA')
@section('content')
@include('admin.agenda.errors')
<form method="GET" class="card ops-search"><label for="search-term">Cliente, contacto, email, teléfono, código Smart Link, lead o nombre de cita</label><div><input id="search-term" name="q" value="{{ $term }}" minlength="2" maxlength="120" required><button type="submit">Buscar</button></div></form>
@if($results)<section class="card"><h2>{{ $results->total() }} resultados</h2>@forelse($results as $result)
@php($target = ['organization'=>'admin.organizations.show','smart-link'=>'admin.smart-links.show','lead'=>'admin.leads.show','appointment'=>'admin.appointments.show'][$result->kind])
<article class="ops-row"><span class="badge">{{ ['organization'=>'Cliente','smart-link'=>'Smart Link','lead'=>'Lead','appointment'=>'Cita'][$result->kind] }}</span><h3><a href="{{ route($target,$result->id) }}">{{ $result->title }}</a></h3>@if($result->organization_id && $result->kind!=='organization')<a href="{{ route('admin.organizations.show',$result->organization_id) }}">Ver cliente asociado</a>@endif</article>
@empty<x-admin.empty-state :title="'No hay resultados para “'.$term.'”.'" description="Prueba con parte del nombre, correo o código." />@endforelse</section>{{ $results->links() }}@else<p class="muted">Escribe al menos dos caracteres para buscar.</p>@endif
@endsection
