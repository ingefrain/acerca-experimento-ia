@extends('labor.shell')
@section('labor')
<section class="card"><h2>Entidades patronales</h2><p>La identidad del empleador es independiente del nombre comercial de la organización.</p>
@forelse($employers as $entity)<article class="labor-row"><a href="{{ route('admin.labor.employer',$entity->id) }}">{{ $entity->legal_name }}</a><span>{{ $entity->status==='active'?'Activa':'Archivada' }}</span></article>@empty<p>Aún no hay entidades patronales.</p>@endforelse</section>
@if($can('employer.manage'))<section class="card"><h2>Agregar entidad patronal</h2>
@include('labor.form',['action'=>route('admin.labor.command.employer.create'),'fields'=>['legal_name'=>['Nombre patronal confirmado','text'],'effective_on'=>['Vigente desde','date']],'submit'=>'Crear entidad'])
</section>@endif
@endsection
