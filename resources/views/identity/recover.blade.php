@extends('layouts.employee')
@section('title','Recuperar acceso')
@section('content')
<h1>Recuperar mi acceso</h1><p>Tu empresa no puede recuperar unilateralmente una cuenta con otros accesos. Elige un factor personal que hayas preparado.</p><div class="employee-grid">
<form class="card" method="POST" action="{{ route('identity.recover.email') }}">@csrf<h2>Correo personal verificado</h2><label>Correo personal<input type="email" name="email" maxlength="255" autocomplete="email" required></label><button class="btn btn-primary">Solicitar enlace</button><p><a href="{{ route('password.request') }}">Recuperación de mi cuenta anterior de Acerca</a></p></form>
<form class="card" method="POST" action="{{ route('identity.recover.code') }}">@csrf<h2>Código personal</h2><label>Nombre de usuario<input name="username" maxlength="32" autocomplete="username" required></label><label>Un código de recuperación<input name="recovery_code" maxlength="100" autocomplete="off" required></label>@include('identity.password-fields')<button class="btn btn-primary">Recuperar con mi código</button></form>
</div><section class="card"><h2>Recuperación supervisada</h2><p>Solicita al responsable autorizado un QR temporal. Si tu cuenta requiere revisión independiente de Acerca, no se restablecerá sin evidencia suficiente. Si aún tienes un código personal, puedes usarlo directamente arriba.</p><p>Para aportar un factor a un caso independiente, abre la dirección del caso que te proporcionen. El factor se introduce sólo en Acerca; no se lo dictes al operador.</p></section>
@endsection
