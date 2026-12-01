<div data-color-field data-fallback="{{ $fallback }}">
<label for="{{ $name }}">{{ $label }}</label>
<div class="color-controls"><input type="color" value="{{ preg_match('/^#[0-9a-fA-F]{6}$/', $value ?? '') ? $value : $fallback }}" aria-label="Elegir {{ mb_strtolower($label) }}" data-color-picker>
<input id="{{ $name }}" name="{{ $name }}" value="{{ $value }}" placeholder="{{ $fallback }}" pattern="#[0-9a-fA-F]{6}" maxlength="7" aria-describedby="{{ $name }}-hint {{ $name }}-error" @fieldAttributes($name, true) data-color-hex></div>
<p id="{{ $name }}-hint" class="muted">{{ $hint }} Vacío usa el color predeterminado.</p>
<p id="{{ $name }}-error" class="editor-error" aria-live="polite" hidden>Escribe un color con # y seis caracteres: 0–9 o A–F.</p>@fieldError($name)
</div>
