@extends('layouts.employee')
@section('title', 'Acceso no disponible')
@section('content')
<div class="employee-heading"><div><p class="employee-eyebrow">ACCESO PERSONAL</p><h1>Este acceso no está disponible</h1><p>La concesión pudo cambiar o dejar de estar vigente.</p></div></div>
<section class="card"><p>Revisa tus organizaciones disponibles o contacta al responsable de la empresa. Tus otros accesos legítimos se conservan.</p><a class="btn" href="{{ route('employee.organizations') }}">Ver mis organizaciones</a></section>
@endsection
