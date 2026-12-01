@forelse($requests as $privacyRequest)
<details class="card"><summary>#{{ $privacyRequest->id }} · {{ \App\Models\PrivacyRequest::TYPES[$privacyRequest->type] }} · <x-privacy-request-status :status="$privacyRequest->status" /></summary>
<p>{{ $privacyRequest->requester_name }} · {{ $privacyRequest->requester_email }}</p>
<p>Recibida: {{ $privacyRequest->requested_at->setTimezone(config('acerca.timezone'))->format('d/m/Y H:i') }} · {{ $privacyRequest->organization_id ? 'Negocio #'.$privacyRequest->organization_id : 'ACERCA' }}</p>
<p class="legal-text">{{ $privacyRequest->description }}</p>
@if($privacyRequest->resolution_notes)<p class="legal-text">Respuesta: {{ $privacyRequest->resolution_notes }}</p>@endif
@if($manage ?? false)
<form method="POST" action="{{ route('admin.privacy-management.update', $privacyRequest) }}">
@formStart('privacy-request-'.$privacyRequest->id) @csrf @method('PATCH')
<label>Estado *<select name="status" @fieldAttributes('status', false)>@foreach(\App\Models\PrivacyRequest::STATUSES as $value=>$label)<option value="{{ $value }}" @selected($formState->old('status', $privacyRequest->status)===$value)>{{ $label }}</option>@endforeach</select>@fieldError('status')</label>
<label>Respuesta al solicitante<textarea name="resolution_notes" maxlength="3000" @fieldAttributes('resolution_notes', false)>{{ $formState->old('resolution_notes', $privacyRequest->resolution_notes) }}</textarea>@fieldError('resolution_notes')</label>
<p class="muted">Esta respuesta será visible para el solicitante. No adjuntes identificaciones ni datos sensibles. Aprobar una solicitud no ejecuta su resolución: realiza y documenta la actuación antes de marcarla completada.</p>
<button type="submit">Guardar seguimiento</button>
</form>
@endif
</details>
@empty<div class="card"><p>No hay solicitudes de privacidad.</p></div>@endforelse
{{ $requests->links() }}
