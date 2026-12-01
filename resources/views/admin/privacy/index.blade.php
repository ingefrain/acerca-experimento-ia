@extends('layouts.admin')
@section('title', 'Configuración · Privacidad')
@section('content')
<p>Gestiona las solicitudes ARCO. La verificación de identidad y la resolución requieren revisión humana.</p>
@include('admin.privacy.request-list', ['manage' => true])
@endsection
