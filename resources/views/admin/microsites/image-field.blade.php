<div data-image-field>
<h3>{{ $label }}</h3><p class="muted">{{ $hint }}</p>
@if($path)<img class="upload-preview" data-current-image src="{{ asset('storage/'.$path) }}" alt="{{ $label }} actual">
<x-admin.switch :form-state="$formState" :name="'remove_'.$name" :label="'Quitar '.$label.' guardado'" :checked="$formState->old('remove_'.$name, false)" on="Quitar al guardar" off="Conservar" />@endif
<label class="image-dropzone" for="{{ $name }}" data-dropzone><span>Arrastra una imagen o haz clic para seleccionar</span><small>JPG, PNG o WebP · máximo 10 MB</small>
<input id="{{ $name }}" name="{{ $name }}" type="file" aria-label="Seleccionar {{ mb_strtolower($label) }}" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" @fieldAttributes($name, true) aria-describedby="{{ $name }}-upload-error" data-image-input></label>
<p class="muted">{{ $name === 'logo' ? 'Recomendado: 600 × 600 px · imagen cuadrada' : 'Recomendado: 620 × 210 px · imagen horizontal' }}</p>
<img class="upload-preview" data-selected-image alt="Vista previa de {{ mb_strtolower($label) }} seleccionado" hidden>
<p data-file-status aria-live="polite" class="muted">{{ $path ? 'Se conserva la imagen actual si no eliges otra.' : 'Sin imagen seleccionada.' }}</p>
<button type="button" class="copy-button" data-clear-file hidden>Quitar archivo seleccionado</button>
<p class="editor-error" id="{{ $name }}-upload-error" data-upload-error aria-live="polite" hidden></p>@fieldError($name)
</div>
