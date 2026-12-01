@extends('layouts.labor-admin')
@section('title','Gestión laboral')
@section('labor-content')
<section class="card"><h1>Gestión laboral</h1><p>Elige la organización donde ejercerás tus facultades. Los permisos y vinculaciones de cada organización son independientes.</p>
@foreach($destinations as $d)
<article><h2>{{ $d['organization'] }}</h2><a href="{{ route('labor.navigation',['org'=>$d['org']]) }}">Abrir mis tareas laborales</a></article>
@endforeach
</section>
@endsection
