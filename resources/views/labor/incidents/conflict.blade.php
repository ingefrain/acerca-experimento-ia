@php($managementContext=count(\App\Attendance\LaborNavigation::groups(auth()->user(),$org))>0)
@extends($managementContext?'layouts.labor-admin':'layouts.employee')
@section('title','Revisar cambios')
@section($managementContext?'labor-content':'content')<section class="card"><h1>Revisa la información actualizada</h1><p role="alert">{{ $message }}</p><p>La operación no se ejecutó. La propuesta y los originales se conservan.</p><a class="btn" href="{{ route('labor.incidents.index',$org) }}">Volver a incidencias</a></section>@endsection
