@extends('layouts.labor-admin')
@section('title','Revisar efecto de la asignación')
@section('labor-content')
<div data-admin-region class="labor-compact"><h1>Revisar efecto</h1><p><strong>{{ $person->name }}</strong> · {{ $person->username }}</p><p>{{ $plan['scope'] }}</p>
<section><h2>{{ count($plan['new']) }} facultades nuevas</h2><p>Vencimiento de las nuevas concesiones: {{ $plan['expires'] }} (UTC).</p><ul>@foreach($plan['new'] as $cap)<li>{{ \App\Attendance\AuthorityProfiles::label($cap) }}</li>@endforeach</ul>@if(!$plan['new'])<p>No se creará ninguna concesión.</p>@endif</section>
@if($plan['kept'])<section><h2>{{ count($plan['kept']) }} facultades ya cubiertas</h2><p>No se duplican ni se extienden. Sus vigencias pueden terminar antes de la fecha solicitada; se conservan exactamente.</p>@foreach($plan['kept'] as $cap=>$rows)<details><summary>{{ \App\Attendance\AuthorityProfiles::label($cap) }}</summary>@foreach($rows as $row)<p>{{ $row['scope'] }} · vence {{ $row['expires_at'] }} UTC.</p>@endforeach</details>@endforeach</section>@endif
<p>Las concesiones de otros ámbitos y facultades no seleccionadas permanecen intactas. Si el acceso cambia antes de confirmar, será necesario revisar de nuevo.</p>
<form method="POST" data-admin-async action="{{ route('labor.flow.access.confirm',$org) }}">@csrf<input type="hidden" name="review_token" value="{{ $token }}"><input type="hidden" name="user_id" value="{{ $person->id }}"><label><input type="checkbox" name="confirm" value="1" required>Confirmo el efecto descrito.</label><div class="admin-view-actions"><button>Confirmar asignación</button><a class="btn btn-secondary" href="{{ route('labor.flow.access.user',[$org,$person->id]) }}">Volver al acceso</a></div></form></div>
@endsection
