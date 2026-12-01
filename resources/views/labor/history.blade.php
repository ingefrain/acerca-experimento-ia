@extends('labor.shell')
@section('labor')
<section class="card"><h2>Historial de {{ $employee->display_name }}</h2><p>Conserva periodos y cambios; no son marcajes de asistencia.</p>@include('labor.periods',['can'=>null])</section>
<section class="card"><h2>Cambios registrados</h2>@foreach($events as $event)
@php($before=json_decode($event->before_data??'{}',true)) @php($after=json_decode($event->after_data,true))
<article class="labor-row"><div><strong>{{ $event->action }}</strong><p>{{ $event->created_at }} · Revisión {{ $event->subject_revision }} · Actor #{{ $event->actor_user_id }}</p>
@foreach(['display_name'=>'Nombre','starts_on'=>'Inicio','ends_on'=>'Fin','status'=>'Estado'] as $key=>$label)@if(array_key_exists($key,$after))<p>{{ $label }}: {{ $before[$key]??'—' }} → {{ $after[$key]??'—' }}</p>@endif @endforeach
</div></article>@endforeach{{ $events->links() }}</section>
@endsection
