@extends('labor.shell')
@section('labor')
<div data-admin-region>
<section class="card"><h2>{{ $identifier->employee_number }} · {{ $employee->display_name }}</h2><p>Padrón: {{ $employee->status==='open'?'Abierto':'Archivado' }} · Número histórico conservado.</p>
<p>Cuenta: {{ $identifier->user_id?'Referencia ligada':'Sin cuenta' }} · Acceso personal: {{ $grant ? \App\Models\EmployeeAccessGrant::LABELS[$grant->status] : 'Sin concesión' }}</p>
<p>Asociación del expediente: {{ $links->firstWhere('status','accepted')?'Aceptada':($links->isNotEmpty()?'Pendiente de aceptación':'Sin asociación aceptada') }}</p>
@if($can('history.view'))<a href="{{ route('admin.labor.history',$employee->id) }}">Consultar historial laboral</a>@else<p>La consulta histórica requiere permiso específico.</p>@endif
@if($can('employee.edit'))<a class="btn" href="?modal=edit-employee" data-dialog-open="edit-employee">Editar empleado</a><x-labor.dialog id="edit-employee" title="Editar empleado">
@include('labor.form',['action'=>route('admin.labor.command.employee.edit',$employee->id),'method'=>'PATCH','async'=>true,'hidden'=>['revision'=>$employee->revision],'fields'=>['display_name'=>['Nombre laboral','text',$employee->display_name],'status'=>['Estado del padrón',['open'=>'Abierto','archived'=>'Archivado'],$employee->status],'note'=>['Motivo','text']],'submit'=>'Guardar ficha'])</x-labor.dialog>@endif</section>
<section class="card"><h2>Relaciones laborales</h2>@include('labor.periods')</section>
@if($can('employment.create') && $can('employer.view'))<section class="card"><h2>Agregar relación laboral</h2><p>Para un empleador anterior usa Recontratar desde su periodo finalizado. La simultaneidad entre entidades requiere motivo explícito.</p>
@include('labor.form',['action'=>route('admin.labor.command.employment.create',$employee->id),'hidden'=>['revision'=>$employee->revision],'fields'=>['employer_entity_id'=>['Entidad patronal',$employers->where('status','active')->pluck('legal_name','id')->all()],'starts_on'=>['Inicio','date'],'calendar_timezone'=>['Zona horaria','text',config('acerca.timezone','America/Mexico_City')],'concurrency_reason'=>['Motivo si existe otra relación simultánea','text','',true]],'scheduleChoice'=>$scheduleOptions,'submit'=>'Crear relación'])</section>@endif
<section class="card"><h2>Asociación con la cuenta</h2><p>Una invitación aceptada no abre automáticamente esta ficha. Comprueba al titular antes de proponer la asociación; él debe aceptarla en su sesión.</p>
@if($can('account.link') && $grant && $identifier->status==='linked' && !$links->firstWhere('status','accepted'))
@include('labor.form',['action'=>route('admin.labor.command.account.propose',$employee->id),'hidden'=>['revision'=>$employee->revision,'identifier_revision'=>$identifier->revision,'grant_revision'=>$grant->revision],'fields'=>['verification_method'=>['Comprobación realizada',['in_person'=>'Comprobación presencial','existing_labor_record'=>'Registro laboral comprobado']],'note'=>['Constancia mínima (sin documentos ni secretos)','text']],'submit'=>'Proponer asociación comprobada'])
@elseif(!$grant)<p>Primero gestiona la invitación por los mecanismos de acceso existentes.</p><a href="{{ route('admin.employee-access.invitations') }}">Incorporación y accesos</a>@endif
@foreach($links as $link)<p>Solicitud #{{ $link->id }} · {{ $link->status==='accepted'?'Aceptada':'Pendiente' }} · Vence: {{ $link->expires_at }}</p>
@if($can('account.link'))@include('labor.form',['action'=>route('admin.labor.command.account.revoke',$link->id),'hidden'=>['revision'=>$link->revision],'fields'=>['close_reason'=>['Motivo',['manager_revoked'=>'Retirar asociación','identity_conflict'=>'Conflicto de identidad']]],'submit'=>'Revocar asociación'])@endif
@endforeach
<p class="labor-note">Si la referencia pertenece a otra persona, detén la asociación y solicita revisión. No se reasignan cuentas ni números desde esta ficha.</p></section>
</div>
@endsection
