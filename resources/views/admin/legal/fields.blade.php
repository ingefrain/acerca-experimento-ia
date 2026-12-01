@php($fieldDocument = $draftDocument ?? $sourceDocument ?? null)
<p class="form-required-note">* Campos obligatorios. Responsable y correo son obligatorios para el aviso propio del negocio.</p>
<div class="grid">
@if($organization)
<input type="hidden" name="type" value="privacy_notice">
<p class="muted">Versión {{ $fieldDocument?->version ?? $nextVersion ?? 1 }} · asignada automáticamente al guardar.</p>
@else
<label>Tipo *<select name="type" required @fieldAttributes('type', false)>@foreach(\App\Models\LegalDocument::TYPES as $value=>$label)@if(!$organization || in_array($value,['privacy_notice','terms']))<option value="{{ $value }}" @selected($formState->old('type', $fieldDocument?->type)===$value)>{{ $label }}</option>@endif @endforeach</select>@fieldError('type')</label>
<label>Versión *<input name="version" type="number" min="1" required value="{{ $formState->old('version', $fieldDocument?->version) }}" @fieldAttributes('version', false)>@fieldError('version')</label>
@endif
<label>Título *<input name="title" required maxlength="255" value="{{ $formState->old('title', $fieldDocument?->title ?? ($organization ? 'Aviso de privacidad del negocio' : null)) }}" @fieldAttributes('title', false)>@fieldError('title')</label>
<label>Vigente desde *<input name="effective_at" type="date" required value="{{ $formState->old('effective_at', $fieldDocument?->effective_at->toDateString() ?? now()->toDateString()) }}" @fieldAttributes('effective_at', false)>@fieldError('effective_at')</label>
<label data-legal-privacy-field>Responsable<input name="responsible_name" maxlength="255" value="{{ $formState->old('responsible_name', $fieldDocument?->responsible_name ?? ($currentNotice ?? null)?->responsible_name) }}" @fieldAttributes('responsible_name', false)>@fieldError('responsible_name')</label>
<label data-legal-privacy-field>Correo de privacidad<input name="privacy_email" type="email" maxlength="255" value="{{ $formState->old('privacy_email', $fieldDocument?->privacy_email ?? ($currentNotice ?? null)?->privacy_email) }}" @fieldAttributes('privacy_email', false)>@fieldError('privacy_email')</label>
<label @if($organization) data-privacy-external @endif>{{ $organization ? "Enlace HTTPS del aviso *" : "URL externa opcional" }}<input name="external_url" type="url" maxlength="2048" value="{{ $formState->old('external_url', $fieldDocument?->external_url ?? ($currentNotice ?? null)?->external_url) }}" @fieldAttributes('external_url', false)>@fieldError('external_url')</label>
</div>
@if($organization)
<dialog class="privacy-generator-modal" data-privacy-generator-modal aria-labelledby="privacy-generator-title">
<h2 id="privacy-generator-title">Borrador provisional de aviso</h2>
<button type="button" class="btn-secondary" data-privacy-generator-close>Cerrar</button>
@include('admin.legal.privacy-generator')
</dialog>
@endif
<div @if($organization) data-privacy-internal data-privacy-editor @endif>
<div class="legal-format-toolbar" role="group" aria-label="{{ $organization ? 'Formato del aviso' : 'Formato del documento' }}">
@foreach(['bold'=>'Negrita','italic'=>'Cursiva','strike'=>'Tachado','underline'=>'Subrayado','bullet'=>'Viñetas','number'=>'Lista numerada','heading'=>'Encabezado'] as $format=>$label)
<button type="button" class="btn-secondary" data-legal-format="{{ $format }}" title="{{ $label }}" aria-label="{{ $label }}">{{ $label }}</button>
@endforeach
</div>
<label>Contenido *<textarea name="content" rows="14" maxlength="50000" required @fieldAttributes('content', false)>{{ $formState->old('content', $fieldDocument?->content ?? ($currentNotice ?? null)?->content) }}</textarea>@fieldError('content')</label>
<p class="muted">Formato ligero: **negrita**, *cursiva*, ~~tachado~~, __subrayado__, - viñetas, 1. listas y # encabezados. El formato se interpreta siempre, también en textos pegados y documentos ya guardados. Revisa la vista previa antes de guardar. No se ejecuta HTML. Las versiones publicadas se conservan.</p>
<button type="button" class="btn-secondary" data-legal-preview-button>Vista previa del texto</button>
<div class="legal-preview" data-legal-preview hidden aria-live="polite"></div>

</div>
