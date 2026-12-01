@extends('layouts.labor-admin')
@section('title','Preparar una obra')
@section('labor-content')
<div data-admin-region data-wizard data-org="{{ $org }}" data-user="{{ auth()->id() }}" data-center="{{ $center?->id }}" data-step="{{ $step }}" data-point="{{ $point?->id }}" data-method="{{ $captureMethod }}" data-base="{{ route('labor.wizard',$org) }}">
<section class="card wizard-shell">
<header class="admin-toolbar"><div><p class="admin-help">Configuración guiada · Paso {{ $step }} de 7</p><h2>{{ $center?->name ?? 'Preparar una obra' }}</h2></div><a class="btn btn-secondary" href="{{ route('labor.navigation') }}">Guardar lugar y salir</a></header>
<p class="admin-help">{{ $done }} comprobaciones guardadas completas. Salir conserva lo ya guardado; no guarda formularios pendientes.</p><progress max="7" value="{{ $step }}" aria-label="Posición del recorrido"></progress>
<div data-wizard-main>
@if($step===1)
<h3>¿Quieres crear una obra o utilizar una existente?</h3>
<div class="wizard-choices">@forelse($centers->where('status','active') as $c)<a class="wizard-choice" data-wizard-nav href="{{ route('labor.wizard',[$org,$c->id]) }}"><strong>{{ $c->name }}</strong><span>{{ $c->label }} · Continuar configuración</span></a>@empty<p>Todavía no hay obras activas dentro de tu alcance. Puedes crear la primera.</p>@endforelse</div>
@if($employers->contains(fn($e)=>$e->status==='active'&&$can('centers.manage',$e->id)))<button type="button" class="btn" data-dialog-open="new-center">Crear obra nueva</button>@else<p>Primero necesitas una entidad patronal activa y la facultad para crear centros.</p>@endif
@if($canEmployer)<button type="button" class="btn btn-secondary" data-dialog-open="wizard-employer">Crear entidad patronal</button>@endif
@elseif($step===2)
<h3>¿Dónde y cómo registrarán la asistencia?</h3><p>Reutiliza un punto o agrega un acceso físico. Los métodos actuales en sitio requieren punto y placa.</p>
<form method="GET" action="{{ $base }}" data-wizard-choice data-navigation-safe><input type="hidden" name="step" value="3"><label>Punto de asistencia<select name="point"><option value="">Seleccionar después</option>@foreach($cp as $p)<option value="{{ $p->id }}" @selected($point?->id===$p->id)>{{ $p->name }}</option>@endforeach</select></label>@include('labor.wizard.methods')<button>Continuar</button></form>
<button type="button" class="btn btn-secondary" data-dialog-open="new-point">Agregar punto</button>
@elseif($step===3)
<h3>¿Quieres reutilizar o preparar una placa QR/NFC?</h3>
@if($captureMethod==='later'||$captureMethod==='pending')<p>Opcional mientras no elijas un método. No necesitas generar una placa sólo para guardar la obra.</p>@endif
@forelse($currentPlates as $plate)<p>Placa vigente en {{ $point->name }}. Puedes reutilizarla sin generar otra.</p><button type="button" class="btn btn-secondary" data-dialog-open="plate-{{ $plate->id }}">Consultar placa existente</button>@empty<p>No hay placa vigente en el punto seleccionado.</p>@endforelse
@if($cp->isNotEmpty())<button type="button" class="btn" data-dialog-open="assign-plate">Generar o reasignar placa</button>@else<a class="btn" data-wizard-nav href="{{ $url(2) }}">Elegir o crear punto</a>@endif
<p class="admin-help">Reasignar conserva historia y exige permisos sobre origen y destino. Consultar QR no registra asistencia.</p>
@elseif($step===4)
<h3>¿Necesitas comprobar la ubicación del checado?</h3>
@if(!$geoVisible)<p>Esta política no es visible con tus facultades. Solicita su revisión; no se supone que esté desactivada.</p>
@elseif($requiredGeo)<p><strong>La empresa exige ubicación.</strong> {{ $geoOk?'El punto seleccionado tiene una geocerca dentro de los límites actuales.':'Falta una geocerca válida para el punto seleccionado.' }}</p>
@else<p>La política empresarial no exige ubicación. Puedes continuar sin geocerca.</p>@endif
@if($geoVisible)<button type="button" class="btn btn-secondary" data-wizard-task="geo" data-task-url="{{ route('labor.flow.geo',$org) }}">Revisar configuración de ubicación</button><p>La política afecta a toda la empresa, no sólo a esta obra. Cambiarla requiere la facultad expresa existente.</p>@endif
@elseif($step===5)
<h3>¿Qué trabajadores estarán autorizados aquí?</h3>
<p>{{ $enabledWorkers }} relaciones vigentes habilitadas. No se repiten asignaciones para una política de cualquier centro activo.</p>
<div class="admin-table-scroll"><table class="admin-table"><thead><tr><th>Trabajador</th><th>Situación</th><th>Acción</th></tr></thead><tbody>@forelse($workers as $w)<tr><td>{{ $w['period']->display_name }}</td><td>{{ $w['allowed']?($w['policy']==='any_active'?'Habilitado por política general':'Asignación vigente'):($w['active']?'Por configurar':'Relación no vigente hoy') }}</td><td>@if(!$w['allowed']&&$w['active'])@if(!$w['policy']&&$can('centers.manage',$center->employer_entity_id))<button type="button" class="btn btn-secondary" data-dialog-open="center-policy" data-employment="{{ $w['period']->id }}">Elegir centros permitidos</button>@elseif($w['policy']==='specific')<button type="button" class="btn btn-secondary" data-dialog-open="center-assignment" data-employment="{{ $w['period']->id }}">Asignar a esta obra</button>@else Solicita revisión al responsable. @endif @endif</td></tr>@empty<tr><td colspan="3">No hay relaciones visibles de esta patronal. Registra una persona o agrega su relación desde la ficha correspondiente.</td></tr>@endforelse</tbody></table></div>
@if($employeeData&&($employeeData['can'])('employee.create'))<button type="button" class="btn" data-dialog-open="new-employee">Registrar trabajador</button><p>Puedes repetir el alta para varias personas. La cuenta personal no se crea automáticamente.</p>@elseif(!$domainContext)<p>La empresa activa del panel es diferente. Cambia explícitamente de empresa antes de incorporar personal; el asistente no cambia el contexto silenciosamente.</p>@else<p>Registrar trabajadores requiere facultades del padrón laboral.</p>@endif
@if($canSchedules)<button type="button" class="btn btn-secondary" data-wizard-task="schedules" data-task-url="{{ route('labor.schedules.index',$org) }}">Crear o asignar horario</button>@endif
@if($employeeData)<details @if(request()->filled('q')||request()->filled('page')) open @endif><summary>Reutilizar un empleado del padrón</summary><p>Busca por nombre o número; agrega una relación si falta, sin duplicar a la persona.</p><form method="GET" action="{{ $base }}" data-wizard-choice data-navigation-safe><input type="hidden" name="step" value="5"><input type="hidden" name="method" value="{{ $captureMethod }}">@if($point)<input type="hidden" name="point" value="{{ $point->id }}">@endif<label>Buscar empleado existente<input type="search" name="q" maxlength="160" value="{{ request('q') }}"></label><button>Buscar</button></form>@foreach($employeeData['employees'] as $existing)@if(!collect($workers)->contains(fn($w)=>$w['period']->employee_id===$existing->id))<button type="button" class="btn btn-secondary" data-wizard-task="employee" data-task-url="{{ route('admin.labor.employee',$existing->id) }}">{{ $existing->display_name }} · Revisar relación</button>@endif @endforeach<p>{{ $employeeData['employees']->total() }} empleados en el resultado. Quienes ya tienen relación con esta patronal aparecen arriba.</p><nav aria-label="Páginas de empleados">@if($employeeData['employees']->previousPageUrl())<a class="btn btn-secondary" data-wizard-nav href="{{ $employeeData['employees']->previousPageUrl() }}">Anteriores</a>@endif @if($employeeData['employees']->nextPageUrl())<a class="btn btn-secondary" data-wizard-nav href="{{ $employeeData['employees']->nextPageUrl() }}">Siguientes</a>@endif</nav></details>@endif
<p class="admin-help">Importación CSV: propuesta futura; todavía no disponible. El horario es opcional y conserva sus vigencias.</p>
@elseif($step===6)
<h3>¿Qué método usarás para comenzar?</h3>
<form method="GET" action="{{ $base }}" data-wizard-choice data-navigation-safe><input type="hidden" name="step" value="7">@if($point)<input type="hidden" name="point" value="{{ $point->id }}">@endif @include('labor.wizard.methods')<button>Ver resumen</button></form>
<p>La elección guía las comprobaciones. No activa dispositivos ni emite credenciales. Puedes preparar otros métodos después.</p>
@else
<h3>Resumen de preparación</h3><p>{{ $indispensable?'Hay requisitos indispensables pendientes o sin evaluar para el método elegido.':'La configuración básica revisada está completa.' }} <strong>Prueba operativa pendiente.</strong></p>
<ul class="wizard-checks">@foreach($checks as $check)<li><strong>{{ $check['label'] }}</strong><span class="wizard-status" data-state="{{ $check['state'] }}">{{ ['complete'=>'Configuración completada','selected'=>'Elegido para esta revisión','required'=>'Pendiente indispensable','unknown'=>'Pendiente de revisión autorizada','recommended'=>'Recomendación','optional'=>'Opcional','test'=>'Prueba operativa pendiente'][$check['state']] }}</span><p>{{ $check['hint'] }}</p></li>@endforeach</ul>
<p>No acredita presencia ni cumplimiento jurídico. No se han creado marcajes por completar este recorrido.</p>
<div class="form-actions"><a class="btn" href="{{ route('labor.flow.center',[$org,$center->id]) }}">Consultar obra</a>@if($captureMethod==='personal'&&$currentPlates->isNotEmpty())<a class="btn btn-secondary" href="{{ route('labor.plate',$currentPlates->first()->public_id) }}">Realizar prueba de checado</a>@endif @if(in_array($captureMethod,['portable','kiosk']))<a class="btn btn-secondary" href="{{ route('labor.flow.terminal.index',$org) }}">Preparar dispositivo de terminal</a>@endif<a class="btn btn-secondary" href="{{ route('labor.navigation') }}">Volver al panel</a></div>
@endif
<nav class="wizard-actions" aria-label="Pasos del asistente">@if($step>1)<a class="btn btn-secondary" data-wizard-nav href="{{ $url($step-1) }}">Anterior</a>@endif @if($step<7&&$center&&$step!==2&&$step!==6)<a class="btn" data-wizard-nav href="{{ $url($step+1) }}">Continuar</a>@endif</nav>
</div>
<div data-wizard-task-host hidden><button type="button" class="btn btn-secondary" data-wizard-back>Volver al paso</button><div data-wizard-task-content></div></div>
<p data-wizard-feedback role="status" aria-live="polite"></p>
</section>
@include('labor.flow.new-center-dialog')
@if($center)@include('labor.flow.center-dialogs')@endif
@if($employeeData)@include('labor.new-employee-dialog',$employeeData)@endif
@if($canEmployer)<x-labor.dialog id="wizard-employer" title="Crear entidad patronal">@include('labor.form',['async'=>true,'action'=>route('admin.labor.command.employer.create'),'fields'=>['legal_name'=>['Nombre patronal confirmado','text'],'effective_on'=>['Vigente desde','date']],'submit'=>'Crear entidad'])</x-labor.dialog>@endif
</div>
@endsection
@push('scripts')<link rel="stylesheet" href="{{ asset('assets/employee/wizard.css') }}"><script src="{{ asset('assets/employee/labor-form.js') }}" defer></script><script src="{{ asset('assets/employee/wizard.js') }}" defer></script>@endpush
