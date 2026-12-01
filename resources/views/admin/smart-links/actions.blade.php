@php
    $nfcUrl = url('/t/'.$link->code).'?s=nfc';
    $qrUrl = url('/t/'.$link->code).'?s=qr';
@endphp
<x-admin.action-menu :label="'Más acciones para '.$link->code">
        <button type="button" data-copy="{{ $nfcUrl }}"><x-admin.icon name="copy" :size="16" />Copiar NFC</button>
        <button type="button" data-copy="{{ $qrUrl }}"><x-admin.icon name="copy" :size="16" />Copiar QR</button>
        <a href="{{ $nfcUrl }}" target="_blank" rel="noopener noreferrer"><x-admin.icon name="external" :size="16" />Abrir NFC</a>
        <a href="{{ $qrUrl }}" target="_blank" rel="noopener noreferrer"><x-admin.icon name="external" :size="16" />Abrir QR</a>
        <hr>
        @can('operate')<form method="POST" action="{{ route('admin.smart-links.duplicate', $link) }}">
@formStart(hash('sha256', (route('admin.smart-links.duplicate', $link)).'|resources/views/admin/smart-links/actions.blade.php:0'))
@csrf<button type="submit">Duplicar</button></form>@endcan
        @can('operate')<form method="POST" action="{{ route('admin.smart-links.toggle', $link) }}" @if($link->is_active) onsubmit="return confirm('¿Desactivar este Smart Link?')" @endif>
@formStart(hash('sha256', (route('admin.smart-links.toggle', $link)).'|resources/views/admin/smart-links/actions.blade.php:1'))
@csrf<button type="submit">{{ $link->is_active ? 'Desactivar' : 'Activar' }}</button></form>@endcan
</x-admin.action-menu>
