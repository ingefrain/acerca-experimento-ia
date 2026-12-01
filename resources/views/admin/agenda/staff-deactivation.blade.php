@if($kind === 'staff' && $record->exists && $record->is_active)
@php($futureCount = app(\App\Services\AgendaConfigurationService::class)->futureAppointments($record)->count())
<input type="hidden" name="expected_future_count" value="{{ $futureCount }}">
<input type="hidden" name="confirm_cancellations" value="0" data-staff-confirm data-future-count="{{ $futureCount }}" data-staff-name="{{ $record->name }}">
@once
@push('scripts')
<dialog id="staff-deactivation-dialog" class="public-link-dialog" aria-labelledby="staff-deactivation-title" style="box-sizing:border-box;width:min(440px,calc(100vw - 24px));max-height:85dvh;overflow-y:auto;border:1px solid #e2e8f0;border-radius:16px;padding:20px;color:#334155;background:#fff">
<h2 id="staff-deactivation-title">Desactivar profesional</h2>
<p data-staff-warning></p><p>Los consumidores recibirán un aviso por correo cuando exista una dirección válida y el servicio de correo esté disponible. Las reservas permanecerán en el historial.</p>
<div class="actions"><button type="button" class="btn btn-secondary" style="min-height:44px" data-staff-cancel>Cancelar</button><button type="button" class="btn" style="min-height:44px;white-space:normal" data-staff-accept>Desactivar y cancelar citas</button></div>
</dialog>
<script src="{{ asset('assets/admin/agenda-staff.js') }}?v={{ filemtime(public_path('assets/admin/agenda-staff.js')) }}" defer></script>
@endpush
@endonce
@endif
