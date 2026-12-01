@php
    $availabilityChecked = $agenda['ready'] && $previewSlots !== null && count($previewSlots) > 0;
    $guideStaff = $agenda['combination']['staff'] ?? $agenda['targetStaff'] ?? $staff;
    $staffUrl = $guideStaff && $guideStaff->id !== $staff?->id
        ? route('admin.appointments.setup', ['organization_id' => $organization->id, 'staff_member_id' => $guideStaff->id,
            'branch_id' => $guideStaff->branch_id, 'section' => 'professionals']).'#professionals'
        : ($staff ? '#staff-editor' : '#new-staff');
    $hoursUrl = $guideStaff && $guideStaff->id !== $staff?->id
        ? route('admin.appointments.setup', ['organization_id' => $organization->id, 'staff_member_id' => $guideStaff->id,
            'branch_id' => $guideStaff->branch_id, 'section' => 'hours']).'#hours' : '#hours';
    $guideSteps = [
        ['label' => 'Servicio', 'done' => $agenda['steps']['service']['done'],
            'message' => $agenda['steps']['service']['message'], 'url' => '#new-service', 'editor' => 'new-service', 'action' => 'Añadir servicio'],
        ['label' => 'Profesional y servicio', 'done' => $agenda['steps']['assignment']['done'],
            'message' => !$agenda['steps']['staff']['done'] ? 'Añade o activa un profesional y asigna el servicio.' : $agenda['steps']['assignment']['message'],
            'url' => $staffUrl, 'editor' => str_starts_with($staffUrl, '#') ? substr($staffUrl, 1) : null,
            'action' => $staff ? 'Configurar profesional y servicios' : 'Añadir profesional'],
        ['label' => 'Horarios compatibles', 'done' => $agenda['ready'],
            'message' => $agenda['ready'] ? 'El horario permite atender el servicio.' : $agenda['steps']['verification']['message'],
            'url' => $hoursUrl, 'editor' => null, 'action' => 'Configurar horarios'],
    ];
    $guideDone = collect($guideSteps)->where('done', true)->count();
    $guideNext = collect($guideSteps)->firstWhere('done', false);
    $guideState = $agenda['ready'] ? 'Tu Agenda está configurada' : 'Configuración pendiente';
@endphp
<section class="card agenda-assistant-card" aria-labelledby="agenda-assistant-heading">
    <h2 id="agenda-assistant-heading">Prepara tu Agenda</h2>
    <p class="agenda-readiness {{ $agenda['ready'] ? 'is-ready' : '' }}" role="status">{{ $guideState }}</p>
    <p>{{ $guideDone }} de 3 pasos completados</p>
    <progress value="{{ $guideDone }}" max="3" aria-label="Progreso de configuración de Agenda"></progress>
    <ol class="agenda-assistant-progress">
        @foreach($guideSteps as $step)<li><span aria-hidden="true">{{ $step['done'] ? '✓' : '○' }}</span> {{ $step['label'] }} <span class="muted">· {{ $step['done'] ? 'Completado' : 'Pendiente' }}</span></li>@endforeach
    </ol>
    @if($guideNext)<p><strong>Siguiente acción:</strong> {{ $guideNext['message'] }}</p>@endif
    @can('operate')
    <button type="button" data-open-agenda-assistant aria-haspopup="dialog" aria-controls="agenda-assistant-dialog">{{ $agenda['ready'] ? 'Revisar configuración' : 'Continuar configuración' }}</button>
    @elseif(!$agenda['ready'])<p class="muted">Solicita a un administrador o editor autorizado que complete la configuración.</p>@endcan
    <p><a href="#availability">Comprobar disponibilidad y compartir</a> <span class="muted">· Acción adicional</span></p>
    @if($availabilityChecked)<p class="muted">Disponibilidad comprobada para {{ request('preview_date') }}. Esta consulta no modifica el progreso de configuración.</p>
    @else<p class="muted">Consultar horarios, abrir el enlace público o compartir el QR no modifica el progreso de configuración.</p>@endif
</section>
@can('operate')
<dialog id="agenda-assistant-dialog" class="agenda-week-dialog agenda-assistant-dialog" aria-labelledby="agenda-assistant-title">
    <div class="agenda-dialog-header"><h2 id="agenda-assistant-title">Prepara tu Agenda</h2><button type="button" class="btn btn-secondary" data-close-agenda-assistant aria-label="Cerrar asistente">Cerrar</button></div>
    <p class="muted">Puedes salir y continuar después. El avance refleja lo que ya guardaste.</p>
    <ol class="agenda-assistant-steps">
    @foreach($guideSteps as $step)
        <li><h3>{{ $loop->iteration }}. {{ $step['label'] }}</h3><p class="muted">{{ $step['done'] ? 'Completado' : 'Pendiente' }} · {{ $step['message'] }}</p>
        <a class="btn {{ $step === $guideNext ? '' : 'btn-secondary' }}" href="{{ $step['url'] }}" data-agenda-assistant-action
            @if($step['editor']) data-open-editor="{{ $step['editor'] }}" @endif>{{ $step['action'] }}</a></li>
    @endforeach
    </ol>
    <h3>Acción adicional</h3><p class="muted">La disponibilidad depende de la fecha consultada; no es un paso de configuración.</p>
    <a class="btn btn-secondary" href="#availability" data-agenda-assistant-action>Comprobar disponibilidad y compartir</a>
</dialog>
@endcan
