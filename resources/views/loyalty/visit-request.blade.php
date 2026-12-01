<link rel="stylesheet" href="{{ asset('assets/loyalty-notices.css') }}">
<section @if($visitRequest && $visitRequest['status'] === 'pending') data-consumer-poll data-poll-kind="visit" data-poll-id="{{ $visitRequest['id'] }}" data-poll-url="{{ route('loyalty.visits.show', ['codigo' => $codigo, 'solicitud' => $visitRequest['id']]) }}" @endif class="card loyalty-visit-request" aria-labelledby="visit-request-title">
    <p data-consumer-notice class="loyalty-notice" role="status" aria-live="polite" aria-atomic="true" hidden></p>
    <h2 id="visit-request-title" class="loyalty-visit-heading">Tu visita</h2>
    @include('loyalty.sound-switch')
    <script src="{{ asset('assets/loyalty-sound.js') }}" data-sound-scope="consumer:{{ $codigo }}" defer></script>
    @if($errors->has('visit'))<p role="alert">{{ $errors->first('visit') }}</p>@endif
    @if($visitRequest)
        <p data-consumer-wait role="status"><strong>{{ ['pending'=>'Pendiente de aprobación', 'approved'=>'¡Visita registrada!', 'rejected'=>'Tu visita no fue autorizada', 'expired'=>'Solicitud vencida'][$visitRequest['status']] }}</strong></p>
        @if($visitRequest['status'] === 'pending')
            <p data-consumer-wait>El personal debe confirmar tu visita. Vence a las {{ $visitRequest['expires_at']->timezone(config('acerca.timezone'))->format('H:i') }} (10 minutos desde la solicitud).</p>
        @elseif($visitRequest['status'] === 'approved')
            <p>El establecimiento acreditó tu visita. Tu tarjeta ya está actualizada.</p>
        @elseif($visitRequest['status'] === 'rejected')
            <p>No se acreditó ninguna visita. Consulta con el personal del establecimiento.</p>
        @else
            <p>Terminó el plazo de aprobación. No se acreditó ninguna visita por esta solicitud.</p>
        @endif
    @endif
    @if(!$visitRequest || $visitRequest['status'] !== 'pending')
        <p>Solicita tu visita cuando estés en el negocio. Sólo el personal puede acreditarla.</p>
    @endif
    <a data-consumer-retry class="btn btn-secondary" hidden href="{{ route('loyalty.visits.show', $codigo) }}">Ver opciones para otra solicitud</a>
    <p data-visit-network role="status" hidden>Sin conexión. El estado volverá a consultarse automáticamente cuando se restablezca la conexión.</p>
    <p data-visit-sending role="status" hidden>Enviando solicitud… El estado se consultará automáticamente; evita enviar otra solicitud mientras tanto.</p>
</section>
<script src="{{ asset('assets/loyalty-consumer-poll.js') }}" defer></script>
<script src="{{ asset('assets/loyalty-visits.js') }}?v={{ filemtime(public_path('assets/loyalty-visits.js')) }}" defer></script>
