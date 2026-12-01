@extends('layouts.employee')
@section('title','Confirmar acción personal')
@section('content')
@if(!$challenge)<section class="card"><h1>Enlace no disponible</h1><p>Solicita un enlace nuevo. No se realizó ningún cambio.</p></section>
@elseif($challenge->purpose==='verify_email' && !auth()->check())
<section class="card"><h1>Verificar mi correo personal</h1><p>Inicia sesión con la cuenta que solicitó el cambio y vuelve a abrir este enlace para confirmarlo.</p><a class="btn" href="{{ route('login') }}">Iniciar sesión</a></section>
@else
<form class="card" method="POST" action="{{ route('identity.challenge.consume',$token) }}">@csrf<h1>{{ $challenge->purpose==='verify_email' ? 'Verificar mi correo personal' : 'Establecer nueva contraseña' }}</h1><p>Abrir este enlace no realiza cambios. Confirma sólo si solicitaste esta acción.</p><input type="hidden" name="purpose" value="{{ $challenge->purpose==='verify_email' ? 'verify_email' : 'recovery' }}">
@if($challenge->purpose==='verify_email')<p>Debes haber iniciado sesión con la cuenta que solicitó el cambio.</p>@else @include('identity.password-fields') @endif
<label class="identity-check"><input type="checkbox" name="confirm" value="1" required>Confirmo que deseo realizar esta acción sobre mi cuenta.</label><button class="btn btn-primary">Confirmar</button></form>
@endif
@endsection
