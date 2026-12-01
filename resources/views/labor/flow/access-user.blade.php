@extends('layouts.labor-admin')
@section('title','Acceso laboral de la persona')
@section('labor-content')
<div data-admin-region><p><a href="{{ route('labor.flow.onboarding',$org) }}">← Accesos por usuario</a></p><header class="admin-view-header"><div><h1>{{ $person->name }}</h1><p>{{ $person->username }} · {{ $organization->name }} · {{ $person->is_active&&!$person->activation_pending?'Cuenta habilitada':'Cuenta no habilitada' }}</p></div><div class="admin-view-actions"><button class="btn" type="button" data-dialog-open="assign-profile">Asignar perfil o facultades</button></div></header>
<p>Los perfiles son referencias de presentación. Cada concesión conserva su alcance y vencimiento; ninguna modificación afecta automáticamente a otros accesos.</p>
@forelse($groups as $g)<section><h2>{{ $g['label'] }}</h2><p><strong>{{ $g['profile'] }}</strong> · {{ $g['live']->pluck('capability')->unique()->count() }} facultades efectivas</p><details><summary>Consultar concesiones individuales ({{ $g['rows']->count() }})</summary><div class="table-responsive"><table class="admin-table"><thead><tr><th>Facultad</th><th>Estado</th><th>Vencimiento exacto</th><th>Acción</th></tr></thead><tbody>
@foreach($g['rows'] as $a)<tr><td>{{ \App\Attendance\AuthorityProfiles::label($a->capability) }}</td><td data-label="Estado">{{ \App\Attendance\AuthorityAccess::effective($a,$person)?'Efectiva':($a->revoked_at?'Revocada':'No efectiva') }}</td><td data-label="Vencimiento">{{ $a->expires_at }} UTC</td><td data-label="Acción">@if(!$a->revoked_at&&(int)$a->granted_by===auth()->id())<button class="btn btn-secondary" type="button" data-dialog-open="revoke-{{ $a->id }}">Revocar esta concesión</button>@else Sólo consulta @endif</td></tr>@endforeach
</tbody></table></div></details></section>
@foreach($g['rows'] as $a)@if(!$a->revoked_at&&(int)$a->granted_by===auth()->id())<x-labor.dialog :id="'revoke-'.$a->id" title="Revisar revocación"><p><strong>{{ $person->name }}</strong> · {{ \App\Attendance\AuthorityProfiles::label($a->capability) }}</p><p>{{ $g['label'] }} · vence {{ $a->expires_at }} UTC.</p><p>Se revoca únicamente esta concesión. Todas sus delegaciones derivadas dejarán de autorizar operaciones. Otras concesiones independientes, accesos personales y roles comerciales se conservan; una concesión distinta puede seguir cubriendo la misma facultad.</p><form method="POST" data-admin-async data-idempotent="true" action="{{ route('labor.flow.access.revoke',[$org,$person->id,$a->id]) }}">@csrf<label><input type="checkbox" name="confirm" value="1" required>Confirmo el alcance de esta revocación.</label><button>Revocar la concesión indicada</button></form></x-labor.dialog>
@endif
@endforeach

@empty<p>Esta persona aún no tiene concesiones en esta organización.</p>@endforelse
@include('labor.flow.access-form')</div>
@endsection
