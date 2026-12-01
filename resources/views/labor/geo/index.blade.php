@extends('layouts.labor-admin')
@section('title','Ubicación de checado')
@section('labor-content')
<link rel="stylesheet" href="{{ asset('assets/employee/flow.css') }}"><script src="{{ asset('assets/employee/geolocation.js') }}" defer></script>
<section class="card"><h1>Ubicación de checado</h1><p>Se solicita una ubicación puntual al checar. No hay seguimiento continuo.</p>
@if($canPolicy)
<details @if(!$policy) open @endif><summary>Política y límites de la organización</summary><form method="POST" action="{{ route('labor.flow.geo.save',$org) }}">@csrf<input type="hidden" name="operation" value="policy">
<label>Geolocalización<select name="mode"><option value="off" @selected(($policy->mode??'off')==='off')>Desactivada</option><option value="required" @selected(($policy->mode??'')==='required')>Solicitar al checar</option></select></label>
@foreach(['min_radius'=>['Radio mínimo (m)',20,5,5000],'max_radius'=>['Radio máximo (m)',500,5,5000],'max_accuracy'=>['Precisión máxima (m)',50,5,1000],'max_age'=>['Antigüedad máxima (segundos)',60,5,300],'timeout_seconds'=>['Espera de ubicación (segundos)',10,3,30]] as $key=>$field)
<label>{{ $field[0] }}<input name="{{ $key }}" type="number" min="{{ $field[2] }}" max="{{ $field[3] }}" value="{{ $policy->$key??$field[1] }}" required></label>
@endforeach
<p>Los radios anteriores que queden fuera de los límites requerirán revisión. No se ajustan automáticamente.</p><button>Guardar política</button></form></details>
@endif
@if($centers->isNotEmpty())
<h2>Configurar obra o punto</h2><form id="geo-fence" method="POST" action="{{ route('labor.flow.geo.save',$org) }}">@csrf<input type="hidden" name="operation" value="fence"><input type="hidden" name="policy_id" value="{{ $policy->id??0 }}">
<label>Obra<select name="center_id" required>@foreach($centers as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach</select></label>
<label>Aplicar a<select name="point_id"><option value="">Todos los puntos sin configuración propia</option>@foreach($points as $p)<option data-center="{{ $p->center_id }}" value="{{ $p->id }}">{{ $p->name }}</option>@endforeach</select></label>
<button type="button" id="geo-use-location">Usar mi ubicación</button><p id="geo-feedback" role="status"></p>
<details class="geo-manual"><summary>Configuración avanzada: coordenadas verificadas</summary><label>Latitud<input name="latitude" type="number" step="any" min="-90" max="90" required></label><label>Longitud<input name="longitude" type="number" step="any" min="-180" max="180" required></label></details>
<label>Radio (metros)<input name="radius" type="number" min="{{ $policy->min_radius??20 }}" max="{{ $policy->max_radius??500 }}" value="{{ max($policy->min_radius??20,min(100,$policy->max_radius??500)) }}" required></label>@include('labor.geo.preview',['geoPreviewOpen'=>true])<button>Guardar ubicación</button></form>
<details><summary>Historial de configuración</summary>@forelse($circles as $f)<p>{{ $centers->firstWhere('id',$f->center_id)?->name }} · {{ $f->point_id?$points->firstWhere('id',$f->point_id)?->name:'Obra completa' }} · {{ $f->radius }} m · {{ $f->created_at }}</p>@empty<p>Sin ubicaciones configuradas.</p>@endforelse</details>
@endif
</section>
@endsection
