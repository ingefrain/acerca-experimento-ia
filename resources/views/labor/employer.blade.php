@extends('labor.shell')
@section('labor')
<section class="card"><h2>Identidad patronal</h2>@if(\App\Attendance\LaborControl::authority(auth()->user(),$organization->id,'privacy.manage',$employer->id))<p><a class="btn btn-secondary" href="{{ route('labor.flow.privacy.manage',[$organization->id,$employer->id]) }}">Aviso de privacidad laboral</a></p>@endif<p>Estado: {{ $employer->status==='active'?'Activa':'Archivada' }}</p>
@foreach($versions as $version)<article class="labor-row"><div><strong>{{ $version->legal_name }}</strong><p>Vigencia: {{ $version->effective_on }} · Versión {{ $version->version }}</p><small>Registrada: {{ $version->created_at }}</small></div></article>@endforeach
@unless($can('history.view'))<p>La consulta del historial requiere una facultad adicional.</p>@endunless</section>
@if($can('employer.manage'))<section class="card"><details><summary>⚙ Configuración avanzada</summary>
<h3>Agregar versión de identidad</h3><p>Si se trata de otro empleador, crea otra entidad. Las versiones anteriores se conservan.</p>
@include('labor.form',['action'=>route('admin.labor.command.employer.identity',$employer->id),'hidden'=>['revision'=>$employer->revision],'fields'=>['legal_name'=>['Nombre confirmado','text'],'effective_on'=>['Fecha efectiva','date'],'change_kind'=>['Motivo',['name_change'=>'Cambio de nombre del mismo empleador','correction'=>'Corrección de datos']],'note'=>['Observación (sin datos sensibles)','text','',true]],'submit'=>'Registrar versión'])
@include('labor.form',['action'=>route('admin.labor.command.employer.state',$employer->id),'method'=>'PATCH','hidden'=>['revision'=>$employer->revision],'fields'=>['status'=>['Estado',['active'=>'Activa','archived'=>'Archivada'],$employer->status]],'submit'=>'Cambiar estado'])
</details></section>@endif
@endsection
