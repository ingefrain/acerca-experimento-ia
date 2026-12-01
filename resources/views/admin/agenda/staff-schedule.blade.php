<div class="section-heading" id="staff-hours"><h2>Horarios y bloqueos</h2><p>Hora de Ciudad de México · Puedes añadir varios rangos por día. Los cambios conservan las citas pendientes y confirmadas.</p></div>
<h3>Horarios semanales</h3>
@foreach(\App\Models\WorkingHour::DAYS as $day => $dayName)
<section class="card"><h3>{{ $dayName }}</h3>
@foreach($staff->workingHours->where('day_of_week', $day) as $hour)
<div class="agenda-hour-row">
@cannot('operate')<p>{{ substr($hour->start_time,0,5) }}–{{ substr($hour->end_time,0,5) }} · {{ $hour->branch?->name ?? 'General' }} · {{ $hour->is_active ? 'Activo' : 'Inactivo' }}</p>@endcannot
@can('operate')<form class="agenda-hour-form" method="POST" action="{{ route('admin.staff.hours.update', [$staff, $hour]) }}">
@formStart(hash('sha256', (route('admin.staff.hours.update', [$staff, $hour])).'|resources/views/admin/agenda/staff-schedule.blade.php:0'))
<p class="form-required-note">* Campos obligatorios. Los demás son opcionales.</p>
@csrf @method('PUT')<input type="hidden" name="day_of_week" value="{{ $day }}">
<label>Desde * <input aria-label="Inicio {{ $dayName }}" type="time" name="start_time" value="{{ $formState->old('start_time', (substr($hour->start_time, 0, 5))) }}" required @fieldAttributes('start_time', false)>@fieldError('start_time')</label><label>Hasta * <input aria-label="Fin {{ $dayName }}" type="time" name="end_time" value="{{ $formState->old('end_time', (substr($hour->end_time, 0, 5))) }}" required @fieldAttributes('end_time', false)>@fieldError('end_time')</label>
<label>Sucursal<select name="branch_id" @fieldAttributes('branch_id', false)>@if(!$staff->branch_id)<option value="" @selected($formState->hasOld('branch_id') ? (string) $formState->old('branch_id') === (string) ('') : (false))>General</option>@endif @foreach($branches as $branch) @if(!$staff->branch_id || $staff->branch_id === $branch->id)<option value="{{ $branch->id }}"  @selected($formState->hasOld('branch_id') ? (string) $formState->old('branch_id') === (string) (($branch->id)) : ($hour->branch_id === $branch->id))>{{ $branch->name }}</option>@endif @endforeach</select>@fieldError('branch_id')</label>
<x-admin.switch :required="true" :form-state="$formState" name="is_active" label="Estado" :checked="$hour->is_active" on="Activo" off="Inactivo" /><button type="submit">Guardar</button>
</form>@endcan @can('operate')<form method="POST" action="{{ route('admin.staff.hours.destroy', [$staff, $hour]) }}" data-confirm="{{ '¿Eliminar este rango de horario?' }}">
@formStart(hash('sha256', (route('admin.staff.hours.destroy', [$staff, $hour])).'|resources/views/admin/agenda/staff-schedule.blade.php:1'))
@csrf @method('DELETE')<button type="submit" class="btn btn-danger">Eliminar rango</button></form>@endcan
</div>
@endforeach
@can('operate')<details><summary class="agenda-add">+ Añadir horario de {{ mb_strtolower($dayName) }}</summary>@can('operate')<form class="agenda-hour-form" method="POST" action="{{ route('admin.staff.hours.store', $staff) }}">
@formStart(hash('sha256', (route('admin.staff.hours.store', $staff)).'|'.$day))
<p class="form-required-note">* Campos obligatorios. Los demás son opcionales.</p>
@csrf<input type="hidden" name="day_of_week" value="{{ $day }}"><input type="hidden" name="is_active" value="1">
<label>Desde * <input type="time" name="start_time" required value="{{ $formState->old('start_time') }}" @fieldAttributes('start_time', false)>@fieldError('start_time')</label><label>Hasta * <input type="time" name="end_time" required value="{{ $formState->old('end_time') }}" @fieldAttributes('end_time', false)>@fieldError('end_time')</label><label>Sucursal<select name="branch_id" @fieldAttributes('branch_id', false)>@if(!$staff->branch_id)<option value="" @selected($formState->hasOld('branch_id') ? (string) $formState->old('branch_id') === (string) ('') : (false))>General</option>@endif @foreach($branches as $branch) @if(!$staff->branch_id || $staff->branch_id === $branch->id)<option value="{{ $branch->id }}" @selected($formState->hasOld('branch_id') ? (string) $formState->old('branch_id') === (string) (($branch->id)) : (false))>{{ $branch->name }}</option>@endif @endforeach</select>@fieldError('branch_id')</label><button type="submit">Añadir</button></form>@endcan</details>@endcan
</section>
@endforeach
<div class="section-heading"><h2>Bloqueos próximos</h2><p>Un bloqueo impide reservar al profesional durante ese intervalo, incluso en otra sucursal.</p></div>
@forelse($staff->scheduleBlocks as $block)
<div class="card record-top"><div><strong>{{ $block->starts_at->setTimezone(config('acerca.timezone'))->format('d/m/Y H:i') }} — {{ $block->ends_at->setTimezone(config('acerca.timezone'))->format('d/m/Y H:i') }}</strong><p>{{ $block->reason ?: 'Sin motivo' }}</p></div>@can('operate')<form method="POST" action="{{ route('admin.staff.blocks.destroy', [$staff, $block]) }}" data-confirm="{{ '¿Eliminar este bloqueo?' }}">
@formStart(hash('sha256', (route('admin.staff.blocks.destroy', [$staff, $block])).'|resources/views/admin/agenda/staff-schedule.blade.php:3'))
@csrf @method('DELETE')<button type="submit" class="btn btn-danger">Eliminar bloqueo</button></form>@endcan</div>
@empty<p class="muted">No hay bloqueos próximos.</p>@endforelse
@can('operate')<form class="card" method="POST" action="{{ route('admin.staff.blocks.store', $staff) }}">
@formStart(hash('sha256', (route('admin.staff.blocks.store', $staff)).'|resources/views/admin/agenda/staff-schedule.blade.php:4'))
<p class="form-required-note">* Campos obligatorios. Los demás son opcionales.</p>
@csrf<h3>Añadir bloqueo</h3>
<input type="hidden" name="branch_id" value="{{ $staff->branch_id }}"><div class="grid"><div><label for="block-start">Inicio (Ciudad de México) *</label><input id="block-start" name="starts_at" type="datetime-local" value="{{ $formState->old('starts_at') }}" required @fieldAttributes('starts_at', true)>@fieldError('starts_at')</div><div><label for="block-end">Fin (Ciudad de México) *</label><input id="block-end" name="ends_at" type="datetime-local" value="{{ $formState->old('ends_at') }}" required @fieldAttributes('ends_at', true)>@fieldError('ends_at')</div></div><label for="reason">Motivo (opcional)</label><input id="reason" name="reason" maxlength="255" value="{{ $formState->old('reason') }}" @fieldAttributes('reason', true)>@fieldError('reason')<div class="form-actions"><button type="submit">Guardar bloqueo</button></div></form>@endcan
