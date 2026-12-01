@forelse($periods as $period)
<article class="labor-period">@if(isset($can)&&config('attendance.schedules_enabled')&&\App\Attendance\Schedules\ScheduleAccess::allows(auth()->user(),$period->organization_id,'schedules.assign',$period))<a href="{{ route('labor.schedules.index',[$period->organization_id,'employment'=>$period->id]) }}">Asignar o cambiar horario</a>@endif<h3>{{ $period->legal_name }}</h3><p><strong>{{ $period->effective_status }}</strong> · {{ $period->starts_on }} — {{ $period->ends_on ?? 'Sin fecha de fin' }}</p><p>Zona: {{ $period->calendar_timezone }} · Periodo #{{ $period->id }}</p>
@if($period->ends_on && $period->effective_status==='Vigente')<p class="labor-note">Baja programada: último día incluido {{ $period->ends_on }}.</p>@endif
@if($period->concurrency_reason)<p>Simultaneidad declarada: {{ $period->concurrency_reason }}</p>@endif
@if(isset($can) && $period->status==='confirmed')
@if(!$period->ends_on && $can('employment.end'))<details><summary>Dar de baja este periodo</summary><p>Conserva la cuenta, otros periodos y accesos. Confirma el último día incluido.</p>
@include('labor.form',['action'=>route('admin.labor.command.employment.end',$period->id),'hidden'=>['revision'=>$period->revision],'fields'=>['ends_on'=>['Último día de relación','date'],'end_reason_code'=>['Motivo',['period_end'=>'Fin del periodo','other'=>'Otro (sin calificación jurídica)']]],'submit'=>'Confirmar baja'])</details>@endif
@if($period->effective_status==='Finalizada' && $can('employment.rehire') && $can('employer.view'))<details><summary>Recontratar con la misma entidad</summary><p>Se conserva la persona y su número; se crea otro periodo.</p>
@include('labor.form',['action'=>route('admin.labor.command.employment.rehire',$period->id),'hidden'=>['revision'=>$period->revision],'fields'=>['starts_on'=>['Nuevo inicio','date'],'concurrency_reason'=>['Motivo si hay simultaneidad','text','',true]],'submit'=>'Confirmar recontratación'])</details>@endif
@if($can('employment.edit') || $can('employment.create') || $can('employment.end'))<details><summary>⚙ Configuración avanzada del periodo</summary>
@if($can('employment.edit'))<h4>Corregir fechas</h4>
@include('labor.form',['action'=>route('admin.labor.command.employment.dates',$period->id),'method'=>'PATCH','hidden'=>['revision'=>$period->revision],'fields'=>['starts_on'=>['Inicio','date',$period->starts_on],'ends_on'=>['Último día incluido','date',$period->ends_on,true],'note'=>['Motivo de corrección','text']],'submit'=>'Registrar corrección'])@endif
@if(!$period->ends_on && $can('employment.create') && $can('employment.end') && $can('employer.view'))<h4>Transferir a otra entidad</h4>
@include('labor.form',['action'=>route('admin.labor.command.employment.transfer',$period->id),'hidden'=>['revision'=>$period->revision],'fields'=>['employer_entity_id'=>['Nueva entidad',$employers->where('status','active')->where('id','!=',$period->employer_entity_id)->pluck('legal_name','id')->all()],'ends_on'=>['Último día en origen','date'],'starts_on'=>['Primer día en destino (día siguiente)','date']],'submit'=>'Confirmar transferencia'])@endif
@if($period->effective_status==='Programada' && $can('employment.end'))<h4>Cancelar relación que aún no comienza</h4>
@include('labor.form',['action'=>route('admin.labor.command.employment.cancel',$period->id),'hidden'=>['revision'=>$period->revision],'fields'=>['note'=>['Motivo','text']],'submit'=>'Confirmar cancelación'])@endif
</details>@endif
@endif</article>
@empty<p>No hay relaciones para mostrar con este permiso.</p>@endforelse
