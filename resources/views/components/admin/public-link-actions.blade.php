@props(['url', 'qrUrl', 'name', 'nfcUrl' => null, 'label' => null, 'actions' => null, 'qrLabel' => 'Ver QR', 'compact' => false])
@php($dialogId = 'public-link-'.\Illuminate\Support\Str::uuid())
<div {{ $attributes->merge(['class' => 'public-link-actions']) }} data-public-link-actions data-url="{{ $url }}" data-name="{{ $name }}" data-nfc-url="{{ $nfcUrl ?: $url }}" @if($actions !== null) data-hide-nfc @endif>
    @if($compact)
    {{ $slot }}
    @if($actions === null || in_array('share', $actions))<button type="button" class="menu-quick-action" data-public-share><x-admin.icon name="share" size="22" /><span>Compartir</span></button>@endif
    @if($actions === null || in_array('qr', $actions))<button type="button" class="menu-quick-action" data-public-qr-open aria-controls="{{ $dialogId }}" aria-label="{{ $qrLabel }}"><x-admin.icon name="qr" size="22" /><span>{{ $qrLabel }}</span></button>@endif
    @if($actions === null || in_array('copy', $actions))<button type="button" class="menu-quick-action" data-public-copy><x-admin.icon name="copy" size="22" /><span>Copiar enlace</span></button>@endif
    @else
    @if($label)
    @if($actions === null || in_array('copy', $actions))<button type="button" class="btn btn-secondary" data-public-copy aria-label="Copiar enlace {{ $label }}">Copiar</button>@endif
    @if($actions === null || in_array('open', $actions))<a class="btn btn-secondary" href="{{ $url }}" target="_blank" rel="noopener noreferrer" aria-label="Abrir enlace {{ $label }}">Abrir</a>@endif
    @if($actions === null || in_array('share', $actions))<button type="button" class="btn btn-secondary" data-public-share aria-label="Compartir enlace {{ $label }}">Compartir</button>@endif
    @if($actions === null || in_array('qr', $actions))<a class="btn btn-secondary" href="{{ $qrUrl }}" data-public-qr-open aria-controls="{{ $dialogId }}" aria-label="Ver QR del enlace {{ $label }}">{{ $qrLabel }}</a>@endif
    @else
    <button type="button" class="btn btn-secondary" data-public-share>Compartir</button>
    <a class="btn btn-secondary" href="{{ $qrUrl }}" data-public-qr-open aria-controls="{{ $dialogId }}">{{ $qrLabel }}</a>
    <button type="button" class="btn btn-secondary" data-public-copy>Copiar enlace</button>
    @endif
    <button type="button" class="btn btn-secondary" data-public-nfc hidden>Escribir en NFC</button>
    <button type="button" class="btn btn-secondary" data-public-nfc-cancel hidden>Cancelar escritura</button>
    @endif
    <span class="public-link-feedback" role="status" aria-live="polite"></span>
    <dialog id="{{ $dialogId }}" class="public-link-dialog" aria-labelledby="{{ $dialogId }}-title">
        <h2 id="{{ $dialogId }}-title">Código QR</h2><p class="public-link-name">{{ $name }}</p>
        <label>Enlace público<input type="url" readonly value="{{ $url }}" data-public-url></label>
        <div class="public-link-variants" role="group" aria-label="Presentación del QR"><button type="button" class="btn btn-secondary" data-qr-variant="0" aria-pressed="false">QR simple</button><button type="button" class="btn btn-secondary" data-qr-variant="1" aria-pressed="true">QR con logo</button></div>
        <img data-public-qr data-src="{{ $qrUrl }}" width="360" height="360" alt="QR de {{ $name }}" loading="lazy">
        <p class="public-link-feedback" role="status" aria-live="polite"></p>
        <div class="public-link-dialog-actions"><button type="button" class="btn btn-secondary" data-public-copy>Copiar enlace</button><button type="button" class="btn btn-secondary" data-public-share>Compartir</button><a class="btn btn-secondary" data-public-download href="{{ $qrUrl }}{{ str_contains($qrUrl, '?') ? '&' : '?' }}logo=1&amp;download=1">Descargar QR PNG</a><button type="button" class="btn" data-public-close>Cerrar</button></div>
    </dialog>
</div>
@once
@push('scripts')<script src="{{ asset('assets/admin/public-links.js') }}?v={{ filemtime(public_path('assets/admin/public-links.js')) }}" defer></script>@endpush
@push('public-link-styles')<link rel="stylesheet" href="{{ asset('assets/admin/public-links.css') }}">@endpush
@endonce
