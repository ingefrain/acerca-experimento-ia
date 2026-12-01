@if($visitRequest && $visitRequest['status'] === 'pending')
    <div class="loyalty-card-visit-cta">
        <button type="button" class="loyalty-card-sound-toggle" role="switch" aria-label="Activar sonido de notificaciones" aria-checked="false" data-loyalty-sound>Activar sonido</button>
    </div>
@else
    <form class="loyalty-card-visit-cta" method="POST" action="{{ route('loyalty.visits.store', $codigo) }}" data-public-visit-form>
        @csrf
        <input type="hidden" name="key" value="{{ $visitKey }}">
        <button class="btn" type="submit">Solicitar visita</button>
    </form>
@endif
