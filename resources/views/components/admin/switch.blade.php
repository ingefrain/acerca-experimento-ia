@props(['name', 'label', 'checked' => false, 'id' => null, 'on' => 'Activo', 'off' => 'Inactivo', 'disabled' => false, 'formState' => null, 'required' => false, 'form' => null])
@php($checked = $formState ? $formState->old($name, $checked) : $checked)
@php($id = $id ?? 'switch-'.\Illuminate\Support\Str::uuid())
<div class="switch-field">
    <input type="hidden" name="{{ $name }}" value="0" @if($form) form="{{ $form }}" @endif @disabled($disabled)>
    <label class="switch-control" for="{{ $id }}">
        <input type="checkbox" role="switch" id="{{ $id }}" name="{{ $name }}" value="1" @if($form) form="{{ $form }}" @endif @checked($checked) @disabled($disabled) {{ $attributes }} @if($formState) {{ $formState->attributes($name) }} @endif>
        <span class="switch-track" aria-hidden="true"></span>
        <span class="switch-copy"><span class="switch-label">@if($required)<span class="form-required" aria-hidden="true">*</span>@endif{{ $label }}</span><span class="switch-state" aria-hidden="true"><span class="switch-on">{{ $on }}</span><span class="switch-off">{{ $off }}</span></span></span>
    </label>
@if($formState) {{ $formState->feedback($name) }} @endif
</div>
