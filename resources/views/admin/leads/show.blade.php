@extends('layouts.admin')
@section('title', $lead->name)
@section('subtitle', 'Detalle del lead')
@section('content')
<div class="page-intro"><div><h2>Solicitud de contacto</h2><p>Recibida el {{ $lead->created_at->format('d/m/Y H:i') }}</p></div><x-admin.button variant="secondary" :href="route('admin.leads.index')">Volver a leads</x-admin.button></div>
<div class="detail-grid">
    <div class="card"><h2>Datos de contacto</h2><dl>
        <dt>Nombre</dt><dd>{{ $lead->name }}</dd><dt>Negocio</dt><dd>{{ $lead->business_name ?: '—' }}</dd><dt>Teléfono</dt><dd>{{ $lead->phone }}</dd><dt>Correo</dt><dd>{{ $lead->email ?: '—' }}</dd><dt>Ciudad</dt><dd>{{ $lead->city ?: '—' }}</dd><dt>Servicio</dt><dd>{{ \App\Models\Lead::SERVICES[$lead->interested_service] ?? '—' }}</dd><dt>Mensaje</dt><dd class="lead-message">{{ $lead->message ?: '—' }}</dd>
    </dl><div class="actions lead-actions">@if($callNumber)<a class="btn btn-secondary" href="tel:{{ $callNumber }}">Llamar</a>@endif @if($whatsappNumber)<a class="btn btn-secondary" href="https://wa.me/{{ $whatsappNumber }}" target="_blank" rel="noopener noreferrer">Abrir WhatsApp</a>@endif @if($lead->email)<a class="btn btn-secondary" href="mailto:{{ $lead->email }}">Enviar email</a>@endif</div></div>
    <div class="card"><h2>Seguimiento</h2><dl><dt>Estado</dt><dd><span class="badge badge-lead-{{ $lead->status }}"><span class="badge-dot"></span>{{ \App\Models\Lead::STATUSES[$lead->status] ?? $lead->status }}</span></dd><dt>Origen</dt><dd>{{ $lead->source }}</dd>@if($lead->resource_name)<dt>Producto o ficha</dt><dd>{{ $lead->resource_name }}</dd>@endif<dt>Creado</dt><dd>{{ $lead->created_at->format('d/m/Y H:i') }}</dd></dl>
        @can('operate')<form method="POST" action="{{ route('admin.leads.status', $lead) }}" class="lead-status-form">
@formStart(hash('sha256', (route('admin.leads.status', $lead)).'|resources/views/admin/leads/show.blade.php:0'))
<p class="form-required-note">* Campos obligatorios. Los demás son opcionales.</p>
@csrf @method('PATCH')<label for="status">Cambiar estado *</label><select id="status" name="status" required @fieldAttributes('status', true)>@foreach(\App\Models\Lead::STATUSES as $value => $label)<option value="{{ $value }}"  @selected($formState->hasOld('status') ? (string) $formState->old('status') === (string) (($value)) : ($lead->status === $value))>{{ $label }}</option>@endforeach</select>@fieldError('status')<button type="submit">Guardar estado</button></form>@endcan
        @if($lead->metadata)<h3>Contexto de la solicitud</h3><dl>@foreach(['consented_at' => 'Consentimiento registrado', 'referrer' => 'Referencia', 'user_agent' => 'Navegador', 'landing_url' => 'Página'] as $key => $label)@if(!empty($lead->metadata[$key]))<dt>{{ $label }}</dt><dd>{{ $lead->metadata[$key] }}</dd>@endif @endforeach</dl>@endif
        @if($notice = $lead->metadata['privacy_notice'] ?? null)
        <h3>Aviso presentado al enviar la consulta</h3><dl><dt>Versión del aviso</dt><dd>{{ $notice['version'] }}</dd><dt>Presentado</dt><dd>{{ $notice['shown_at'] }}</dd><dt>Solicitud enviada</dt><dd>{{ $notice['submitted_at'] }}</dd><dt>Finalidad</dt><dd>Responder la consulta, sin autorización de marketing.</dd></dl>
        @endif
    </div>
</div>
@endsection
