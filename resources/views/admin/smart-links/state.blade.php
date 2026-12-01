@can('operate')
<form class="quick-state" method="POST" action="{{ route('admin.smart-links.toggle', $link) }}" @if($link->is_active) onsubmit="return confirm('¿Desactivar este Smart Link?')" @endif>
@formStart(hash('sha256', (route('admin.smart-links.toggle', $link)).'|resources/views/admin/smart-links/state.blade.php:0'))

    @csrf
    <x-admin.switch :form-state="$formState" name="is_active" :checked="$link->is_active" :label="'Estado de '.$link->code" data-switch-submit />
    <noscript><button type="submit">{{ $link->is_active ? 'Desactivar' : 'Activar' }}</button></noscript>
</form>
@else
<x-admin.badge :status="$link->is_active ? 'active' : 'inactive'" />
@endcan
