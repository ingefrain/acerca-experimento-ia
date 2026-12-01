<dialog id="{{ $editorId }}" class="agenda-week-dialog agenda-resource-dialog" data-resource-dialog aria-labelledby="{{ $editorId }}-title">
<div class="agenda-dialog-header"><h2 id="{{ $editorId }}-title">{{ $record->exists ? 'Editar' : 'Añadir' }} {{ $kind === 'services' ? 'servicio' : 'profesional' }}</h2><button type="button" class="btn agenda-edit-button" data-close-resource>Cerrar</button></div>
@include('admin.agenda.setup-resource')
</dialog>
