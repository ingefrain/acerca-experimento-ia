<div class="link-icon-choice"><span>Icono automático</span><div data-icon-preview>
@foreach($linkTypes as $iconType=>$iconLabel)<span data-icon-type="{{ $iconType }}" @if($currentType !== $iconType) hidden @endif>@include('microsites.icon', ['type'=>$iconType]) {{ $iconLabel }}</span>@endforeach
</div><small>Se elige según el tipo de enlace.</small></div>
