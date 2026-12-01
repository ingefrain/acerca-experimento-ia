@extends('layouts.admin')
@section('title', 'Nueva contraseña')
@section('styles')<link rel="stylesheet" href="{{ asset('assets/auth/password.css') }}">@endsection
@section('content')
<form class="card" method="POST" action="{{ route('password.update') }}">
    @formStart('password-reset')
    @csrf
    <input type="hidden" name="token" value="{{ $token }}">
    <label for="reset-email">Correo electrónico *</label>
    <input id="reset-email" type="email" name="email" autocomplete="username" required maxlength="255" value="{{ $formState->old('email', $email) }}" @fieldAttributes('email', true)>@fieldError('email')
    @include('auth.password-fields',['passwordPrefix'=>'reset'])
    <p><button type="submit">Guardar contraseña</button></p>
    <a href="{{ route('password.request') }}">Solicitar otro enlace</a>
</form>
@endsection
@push('scripts')<script src="{{ asset('assets/auth/password.js') }}" defer></script>@endpush
