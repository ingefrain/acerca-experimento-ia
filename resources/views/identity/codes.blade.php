@extends('layouts.employee')
@section('title','Códigos personales')
@section('content')
<section class="card"><h1>Guarda tus códigos personales</h1><p>Se muestran una sola vez. No los compartas con tu empresa, responsables ni operadores de soporte. Cada uno permite recuperar tu cuenta.</p><ul class="identity-codes">@foreach($codes as $code)<li><code>{{ $code }}</code></li>@endforeach</ul><a class="btn" href="{{ route('identity.account') }}">Ya los guardé</a></section>
@endsection
