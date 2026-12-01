@extends('layouts.employee')
@section('title','Mi horario')
@section('content')
<link rel="stylesheet" href="{{ asset('assets/employee/schedules.css') }}">
<section class="card"><h1>Mi horario y descansos</h1><p>Consulta informativa de tus relaciones laborales. Se conservan los hechos registrados.</p>
@forelse($items as $item)<article><h2>Relación desde {{ $item['period']->starts_on }}</h2>@include('labor.schedules.summary',['scheduleSummary'=>$item['summary']])<details><summary>Vigencias e historial</summary>@foreach($item['assignments'] as $a)<p>{{ $a->layer==='exception'?'Excepción':'Horario habitual' }} · Desde {{ $a->valid_from }}{{ $a->valid_until?' hasta '.\Carbon\CarbonImmutable::parse($a->valid_until)->subDay()->toDateString():'' }} · {{ $a->superseded_at?'Histórico':'Programado' }}</p>@endforeach</details></article>@empty<p>Sin relaciones laborales para consultar.</p>@endforelse</section>
@endsection
