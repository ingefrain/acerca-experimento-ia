@extends('layouts.labor-admin')
@section('title','Avisos de privacidad laboral')
@section('labor-content')
<section class="card"><h2>Avisos por entidad patronal</h2><p>Prepara un borrador, revísalo y autoriza su publicación. Las constancias de recepción y versiones anteriores se conservan.</p>@forelse($employers as $employer)<article class="labor-row"><div><strong>{{ $employer->label }}</strong><p>{{ $employer->notice?'Aviso vigente':'Sin aviso vigente' }}</p></div><a class="btn btn-secondary" href="{{ route('labor.flow.privacy.manage',[$org,$employer->id]) }}">Administrar aviso</a></article>@empty<p>No hay entidades patronales dentro de tu alcance. Solicita su configuración al responsable.</p>@endforelse</section>
@endsection
