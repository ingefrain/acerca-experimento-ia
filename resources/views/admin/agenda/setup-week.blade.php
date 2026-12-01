@php($weekHours = $staff->workingHours->filter(fn ($hour) => $hour->branch_id === $branchId))
@php($defaultRanges = $weekHours->where('is_active', true)->where('day_of_week', $weekHours->where('is_active', true)->sortBy('day_of_week')->first()?->day_of_week)->map(fn ($hour) => ['start_time' => substr($hour->start_time, 0, 5), 'end_time' => substr($hour->end_time, 0, 5)])->values()->all())
<h3 class="agenda-current-week">Semana actual</h3>
<div class="agenda-week-summary" aria-label="Semana guardada">
@foreach(\App\Models\WorkingHour::DAYS as $day => $name)
@php($dayHours = $staff->workingHours->where('day_of_week', $day)->where('is_active', true)->filter(fn ($hour) => $hour->branch_id === $branchId || ($branchId && $hour->branch_id === null)))
<div><strong>{{ $name }}</strong><span>{{ $dayHours->map(fn ($hour) => substr($hour->start_time, 0, 5).'–'.substr($hour->end_time, 0, 5).($branchId && $hour->branch_id === null ? ' (general)' : ''))->join(' · ') ?: 'Cerrado' }}</span></div>
@endforeach</div>
@if($branchId && $staff->workingHours->whereNull('branch_id')->where('is_active', true)->isNotEmpty())<p class="muted">También se aplican los horarios generales del profesional. Selecciona «General» para revisarlos.</p>@endif
@can('operate')
<div class="agenda-week-actions">
<button type="button" class="btn" data-open-week aria-haspopup="dialog" aria-controls="agenda-week-dialog">Definir horarios</button>
<button type="button" class="btn btn-secondary" data-toggle-options aria-expanded="false" aria-controls="options">Opciones avanzadas</button>
</div>
<dialog id="agenda-week-dialog" class="agenda-week-dialog" aria-labelledby="agenda-week-title">
<div class="agenda-dialog-header"><h3 id="agenda-week-title">Definir horarios</h3><button type="button" class="btn btn-secondary" data-close-week aria-label="Cerrar horarios">Cerrar</button></div>
<form id="agenda-week-form" method="POST" action="{{ route('admin.staff.week.update', $staff) }}" data-week-form data-agenda-edit data-existing-days='@json($weekHours->pluck("day_of_week")->unique()->values())'>
@formStart('agenda-week-'.$staff->id.'-'.$branchId)
@csrf @method('PUT') @include('admin.agenda.setup-context', ['section' => 'hours'])
<input type="hidden" name="branch_id" value="{{ $branchId }}">
<p>Aplica el mismo horario a los días seleccionados. Los demás días se conservan.</p>
<p class="muted">Puedes definir un horario continuo o añadir un descanso de comida. Por ejemplo: 09:00–19:00 con descanso de 14:00 a 15:00 permite reservar sólo de 09:00–14:00 y 15:00–19:00. Para horarios distintos, guarda cada día por separado.</p>
<div data-ranges>
@foreach($formState->old('ranges', $defaultRanges ?: [['start_time' => '09:00', 'end_time' => '18:00']]) as $index => $range)
@include('admin.agenda.setup-range')
@endforeach</div>
@fieldError('ranges')
<div class="actions"><button type="button" class="btn btn-secondary" data-add-break>Agregar descanso / comida</button><button type="button" class="btn btn-secondary" data-add-range>Agregar otro turno</button></div>
<fieldset class="agenda-days"><legend>Aplicar a</legend>@foreach(\App\Models\WorkingHour::DAYS as $day => $name)<label><input type="checkbox" name="days[]" value="{{ $day }}"> {{ $name }}</label>@endforeach @fieldError('days')</fieldset>
<label><input type="checkbox" name="closed" value="1" data-closed @checked($formState->old('closed', false))> Marcar los días seleccionados como cerrados</label>


<div class="agenda-replace-warning" data-replace-warning @if($weekHours->isEmpty()) hidden @endif><p data-replace-message>Los días seleccionados que ya tienen horarios reemplazarán su configuración actual en esta sucursal.</p><label><input type="checkbox" name="replace_existing" value="1" @checked($formState->old('replace_existing', false))> Confirmo reemplazar los horarios de esos días.</label>@fieldError('replace_existing')</div>
@fieldError('start_time')
<div class="form-actions"><button type="submit">Aplicar horario</button></div>
</form>
</dialog>
<template id="agenda-range-template">@include('admin.agenda.setup-range', ['index' => '__index__', 'range' => ['start_time' => '', 'end_time' => '']])</template>
<details data-editor id="options"><summary hidden>Opciones avanzadas</summary><h3>Ausencias y vacaciones</h3><p>Impiden reservar al profesional durante ese periodo, incluso en otra sucursal.</p>
@forelse($staff->scheduleBlocks as $block)<div class="agenda-service"><p>{{ $block->starts_at->setTimezone(config('acerca.timezone'))->format('d/m/Y H:i') }} — {{ $block->ends_at->setTimezone(config('acerca.timezone'))->format('d/m/Y H:i') }} · {{ $block->reason ?: 'Ausencia' }}</p><form method="POST" action="{{ route('admin.staff.blocks.destroy', [$staff, $block]) }}" data-confirm="¿Eliminar esta ausencia?">@csrf @method('DELETE')@include('admin.agenda.setup-context', ['section' => 'options'])<button type="submit" class="btn btn-secondary">Eliminar ausencia</button></form></div>@empty<p>No hay ausencias próximas.</p>@endforelse
<form method="POST" action="{{ route('admin.staff.blocks.store', $staff) }}" data-agenda-edit>
@formStart('agenda-absence-'.$staff->id)
@csrf @include('admin.agenda.setup-context', ['section' => 'options'])<input type="hidden" name="branch_id" value="{{ $branchId }}"><div class="grid"><label>Inicio * <input name="starts_at" type="datetime-local" value="{{ $formState->old('starts_at') }}" required @fieldAttributes('starts_at', false)>@fieldError('starts_at')</label><label>Fin * <input name="ends_at" type="datetime-local" value="{{ $formState->old('ends_at') }}" required @fieldAttributes('ends_at', false)>@fieldError('ends_at')</label></div><label>Motivo <input name="reason" maxlength="255" value="{{ $formState->old('reason') }}"></label><div class="form-actions"><button type="submit">Guardar ausencia</button></div></form>
</details>
@endcan
