@extends('layouts.employee')
@section('title','Mi expediente laboral')
@section('content')
@if(config('attendance.incidents_enabled'))<a href="{{ route('labor.incidents.own',$grant->organization_id) }}">Mis aclaraciones</a>@endif
@if(config('attendance.journeys_enabled'))<a href="{{ route('labor.journeys.own',$grant->organization_id) }}">Mis jornadas</a>@endif
@if(config('attendance.schedules_enabled'))<a href="{{ route('labor.schedules.own',$grant->organization_id) }}">Mi horario y descansos</a>@endif
<link rel="stylesheet" href="{{ asset('assets/employee/labor.css') }}">
<div class="labor-page">
@if(config('attendance.portal_enabled',false) === true)
<nav class="actions" aria-label="Navegación laboral personal"><a href="{{ route('employee.home') }}">Mi espacio</a><a href="{{ route('employee.organizations') }}">Cambiar organización</a></nav>
@if($grant->status==='historical')<x-labor.notice title="Consulta histórica"><p>La baja laboral no cancela tu cuenta. Sólo se muestran los datos propios que tu acceso vigente permite consultar; no hay registro de asistencia disponible.</p></x-labor.notice>@endif
@endif
<section class="card"><h1>Mi expediente laboral</h1><p>{{ $grant->organization->name }}</p>
@if($employee)<h2>{{ $employee->display_name }}</h2><p>Consulta personal de tus periodos. Una baja no cancela tu cuenta de Acerca.</p>
@else<p>Tu expediente se mostrará después de una asociación comprobada y tu aceptación. Esto no modifica tus otros accesos.</p>@endif</section>
@foreach($links as $link)<section class="card"><h2>Número {{ $link->employee_number }}</h2>
@if($link->status==='pending')<p>Solicitud de asociación · Vence: {{ $link->expires_at }}. Confirma únicamente si reconoces esta organización y tu número.</p>
@if(\Carbon\CarbonImmutable::parse($link->expires_at)->isFuture())
@include('labor.form',['action'=>route('employee.labor.accept',$link->id),'hidden'=>['revision'=>$link->revision],'fields'=>['current_password'=>['Tu contraseña actual','password']],'submit'=>'Aceptar asociación de mi expediente'])@else<p role="status">La solicitud venció. Solicita una nueva comprobación.</p>@endif
@include('labor.form',['action'=>route('employee.labor.reject',$link->id),'hidden'=>['revision'=>$link->revision],'fields'=>['current_password'=>['Tu contraseña actual','password']],'submit'=>'No reconozco esta asociación'])
@elseif($link->status==='revoked')
<x-labor.state label="Asociación revocada" /><p>Esta asociación ya no permite consultar el expediente. Una nueva asociación requiere comprobación y aceptación. Tus otros accesos se conservan.</p>
@else<p>Asociación aceptada. Acceso: {{ \App\Models\EmployeeAccessGrant::LABELS[$grant->status] }}.</p><details><summary>⚙ Configuración avanzada</summary>
@include('labor.form',['action'=>route('employee.labor.revoke',$link->id),'hidden'=>['revision'=>$link->revision],'fields'=>['current_password'=>['Tu contraseña actual','password']],'submit'=>'Revocar mi asociación'])</details>@endif</section>@endforeach
@if($employee)<section class="card"><h2>Mis relaciones e historial</h2>
@if(config('attendance.binding_enabled'))<a href="{{ route('labor.flow.binding',$grant->organization_id) }}">Mi navegador de checado</a>@endif
@if(config('attendance.marking_enabled'))<a href="{{ route('labor.flow.history',$grant->organization_id) }}">Mis checados</a>@endif
@if(config('attendance.privacy_enabled'))<a href="{{ route('labor.flow.notices',$grant->organization_id) }}">Mis avisos y recibos</a>@endif
@include('labor.periods')</section>@endif</div>
@endsection
