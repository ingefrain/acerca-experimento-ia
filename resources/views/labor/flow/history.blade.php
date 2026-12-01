@extends('layouts.employee')
@section('title','Mis checados')
@section('content')
<section class="card"><h1>Mis checados</h1><p>Los originales se conservan. Un registro pendiente requiere revisión y no constituye un cálculo final.</p>
@forelse($records as $r)@php($receipt=json_decode($r->receipt_json,true))
<article><h2>{{ \App\Attendance\LaborAttendanceState::EVENTS[$r->kind] }} · {{ $r->result==='applied'?'Confirmada':'Pendiente de revisión' }}</h2><p>{{ $receipt['center'] }} · {{ $receipt['point'] }} · {{ $receipt['received_at'] }}</p><details><summary>⚙ Datos del comprobante</summary><p>Comando {{ $r->command_id }} · Motivo {{ $r->reason }}</p></details></article>
@empty<p>Aún no hay registros.</p>@endforelse
{{ $records->links() }}</section>
@endsection
