<form method="POST" action="{{ route('admin.'.$kind.'.toggle', $record) }}" data-agenda-toggle data-submit-local>
@csrf
@include('admin.agenda.setup-context')
@if($kind === 'staff')
<input type="hidden" name="is_active" value="{{ $record->is_active ? 0 : 1 }}">
@include('admin.agenda.staff-deactivation')
@endif
<button type="submit" class="agenda-state-switch switch-control" role="switch" aria-checked="{{ $record->is_active ? 'true' : 'false' }}" aria-label="Estado de {{ $record->name }}">
<span class="switch-track" aria-hidden="true"></span><span>{{ $record->is_active ? 'Activo' : 'Inactivo' }}</span>
</button>
<p class="muted" data-toggle-message role="status" aria-live="polite" hidden></p>
</form>
