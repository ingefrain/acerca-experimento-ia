@php
    // Present the existing structural result; availability rules remain in the services.
    $nextStep = collect($agenda['steps'])->except(['test'])->search(fn ($step) => !$step['done']);
    $nextStaff = $agenda['targetStaff'] ?? $staff;
    $nextSection = $nextStep === 'assignment' ? 'professionals' : 'hours';
    $nextUrl = $nextStaff?->id === $staff?->id ? '#'.$nextSection : route('admin.appointments.setup', [
        'organization_id' => $organization->id, 'staff_member_id' => $nextStaff?->id,
        'branch_id' => $nextStaff?->branch_id, 'section' => $nextSection,
    ]).'#'.$nextSection;
    $nextMessage = match ($nextStep) {
        'service' => $staff ? 'Primero añade un servicio y asígnalo a '.$staff->name.'.' : 'Primero añade un servicio que tus clientes puedan reservar.',
        'staff' => 'Añade un profesional para atender tus servicios.',
        'assignment' => 'Asigna un servicio activo a '.($nextStaff?->name ?? 'un profesional').'.',
        'hours' => 'Configura el horario de '.($nextStaff?->name ?? 'tu profesional').'.',
        default => 'Revisa los horarios y la duración de los servicios para completar la configuración.',
    };
@endphp
<p class="agenda-readiness {{ $agenda['ready'] ? 'is-ready' : '' }}">{{ $agenda['ready'] ? '✓ Configuración completa' : '● Configuración pendiente' }}</p>
@if(!$agenda['ready'])
<p>{{ $nextMessage }}</p>
@can('operate')
@if($nextStep === 'service')<a class="btn" href="#new-service" data-open-editor="new-service">+ Añadir servicio</a>
@elseif($nextStep === 'staff')<a class="btn" href="#new-staff" data-open-editor="new-staff">+ Añadir profesional</a>
@elseif($nextStep === 'assignment' && $nextStaff?->id === $staff?->id)<a class="btn" href="#staff-editor" data-open-editor="staff-editor" data-focus-assignments>Asignar servicios</a>
@else<a class="btn" href="{{ $nextUrl }}">{{ $nextStep === 'assignment' ? 'Asignar servicios' : 'Configurar horario' }}</a>
@endif
@endcan
@endif
<details class="agenda-diagnostics"><summary>Ver detalles</summary>
<p>{{ $agenda['ready'] ? 'Configuración compatible. Consulta una fecha para comprobar horarios libres.' : $agenda['steps']['verification']['message'] }}</p>
@if(!$agenda['ready'])<ul>@foreach(collect($agenda['steps'])->except(['verification', 'test']) as $step)@if(!$step['done'])<li>{{ $step['message'] }}</li>@endif @endforeach</ul>@endif
@foreach($staffDiagnostics as $diagnostic)<p>{{ $diagnostic }}</p>@endforeach
</details>
