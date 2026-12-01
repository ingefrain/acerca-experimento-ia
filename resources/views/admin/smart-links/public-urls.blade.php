@php
    $directUrl = url('/t/'.$link->code);
    $nfcUrl = url('/t/'.$link->code).'?s=nfc';
    $qrUrl = url('/t/'.$link->code).'?s=qr';
@endphp
<div class="smart-public-urls">
<section class="smart-url-area" aria-label="Link directo">
<h3><x-admin.icon name="link" /> Link directo</h3>
<x-admin.public-link-actions :url="$directUrl" :qr-url="route('admin.smart-links.share-qr', $link)" :name="$link->name" label="directo" :actions="['share']" />
</section>
@foreach(['NFC'=>$nfcUrl, 'QR'=>$qrUrl] as $label=>$url)
<section class="smart-url-area" aria-label="Enlace {{ $label }}">
<h3><x-admin.icon :name="$label === 'NFC' ? 'nfc' : 'qr'" /> {{ $label }}</h3>
<x-admin.public-link-actions :url="$url" :nfc-url="$nfcUrl" :qr-url="route('admin.smart-links.share-qr', [$link, 'source'=>strtolower($label)])" :name="$link->name" :label="$label" :actions="$label === 'NFC' ? ['copy','open'] : ['copy','open','qr']" />
</section>
@endforeach
</div>
