<div class="card">
<h2>Soluciones contratadas</h2>
@if($contract->commercial_terms_confirmed_at)
    @include('admin.commercial.snapshot', ['rows' => $contract->solutions])
    <p class="muted">Condiciones fijadas el {{ $contract->commercial_terms_confirmed_at->setTimezone(config('acerca.timezone'))->format('d/m/Y H:i') }} · {{ $contract->commercialTermsConfirmedBy?->name ?? 'Registro automático o usuario no disponible' }}. Este registro no representa aceptación del cliente.</p>
    <p class="muted">Zona horaria contractual: {{ $contract->usage_timezone }}.</p>
@else
    <p>Esta suscripción no contiene un snapshot comercial completo.</p>
@endif
<p class="muted">Estas condiciones se conservan para esta contratación. Agenda, Fidelización y Fichas aplican sus capacidades operativas. La medición y los límites de visualizaciones de Menú digital están pendientes. No se generan cobros por uso.</p>
</div>
