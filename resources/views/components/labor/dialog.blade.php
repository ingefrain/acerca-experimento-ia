@props(['id','title'])
<dialog id="{{ $id }}" class="agenda-week-dialog admin-labor-dialog" data-admin-dialog aria-labelledby="{{ $id }}-title" @if(request('modal')===$id) open @endif>
<header class="agenda-dialog-header"><h2 id="{{ $id }}-title">{{ $title }}</h2><button type="button" class="btn btn-secondary" data-dialog-close aria-label="Cerrar {{ $title }}">Cerrar</button></header>
{{ $slot }}
<div data-discard-prompt hidden role="alert"><p>Hay cambios sin guardar. ¿Quieres descartarlos?</p><div class="form-actions"><button type="button" class="btn btn-secondary" data-discard-stay>Seguir editando</button><button type="button" class="btn btn-secondary" data-discard-confirm>Descartar cambios</button></div></div>
</dialog>
