@extends('layouts.labor-admin')

@section('title','Control de asistencia')
@section('labor-content')
<div class="labor-page"><p>Prepara la operación y consulta las tareas autorizadas en los grupos de navegación.</p>
@if(\App\Attendance\LocalAcceptance::operator(auth()->user()))<p><a class="btn" href="{{ route('labor.acceptance') }}">Incorporar empresa ficticia · evaluación local</a></p>@endif
@if(count($destinations)>1)<form method="POST" action="{{ route('labor.navigation.select') }}">@csrf<label>Organización activa<select name="organization">@foreach($destinations as $d)<option value="{{ $d['org'] }}" @selected($d['org']===$org)>{{ $d['organization'] }}</option>@endforeach</select></label><button>Seleccionar organización</button></form>@endif
@foreach($operators as $o)<p>{{ $o->name }} · <a href="{{ route('labor.flow.onboarding',$o->id) }}">Incorporación y facultades expresas</a></p>@endforeach
@if($onboarding && !$groups)<p>La incorporación no concede acceso a expedientes laborales. Ingresa como el responsable autorizado para operarlos.</p>@endif
@if(!$groups)<section class="labor-compact"><h2>Continúa con la cuenta autorizada</h2><p>Tu cuenta puede incorporar empresas y comprobar responsables, pero no tiene facultades para operar sus expedientes. Utiliza las acciones de incorporación de arriba o cambia a la cuenta del responsable laboral.</p><form method="POST" action="{{ route('logout') }}">@csrf<button>Cerrar sesión y cambiar de cuenta</button></form></section>@endif
@if($setup && $setup['visible']>0)@include('labor.setup')@endif
</div>
@endsection

