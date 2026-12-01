@props(['name'=>'code','maximum'=>8,'value'=>'','availability'=>null,'readonly'=>false])
@php($codeId='company-code-'.\Illuminate\Support\Str::random(8))
<div data-company-code data-maximum="{{ $maximum }}" @if($availability) data-availability="{{ $availability }}" @endif>
<label for="{{ $codeId }}">Código de empresa</label><input id="{{ $codeId }}" name="{{ $name }}" value="{{ $value }}" required maxlength="{{ $maximum }}" pattern="[A-Za-z][A-Za-z0-9]{2,{{ $maximum-1 }}}" data-code-input autocomplete="off" autocapitalize="characters" spellcheck="false" @readonly($readonly) aria-describedby="{{ $codeId }}-help {{ $codeId }}-rules {{ $codeId }}-status">
<p id="{{ $codeId }}-help" class="code-help">De 3 a {{ $maximum }} caracteres. Empieza con una letra; usa sólo letras A–Z y números, sin espacios ni acentos. Ejemplo: <strong>FICTICIA</strong>. Las minúsculas se convierten a mayúsculas.</p>
<ul id="{{ $codeId }}-rules" class="code-rules" aria-label="Requisitos del código"><li data-code-rule="length">○ Entre 3 y {{ $maximum }} caracteres</li><li data-code-rule="first">○ Comienza con letra</li><li data-code-rule="characters">○ Sólo letras A–Z y números</li></ul>
<p id="{{ $codeId }}-status" data-code-status role="status" aria-live="polite">{{ $readonly?'Código asignado; se conserva.':($availability?'Escribe un código válido para comprobar su disponibilidad.':'La disponibilidad se valida al guardar.') }}</p>
@if($availability)<button type="button" data-code-retry hidden>Volver a comprobar</button><small>La consulta no reserva el código. La disponibilidad se confirma al guardar.</small>@endif
</div>
@once<link rel="stylesheet" href="{{ asset('assets/forms/company-code.css') }}"><script src="{{ asset('assets/forms/company-code.js') }}" defer></script>@endonce
