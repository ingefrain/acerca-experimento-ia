<section class="card" aria-label="Oferta en evaluación">
    <h2>Tu oferta en evaluación</h2>
    <p><strong>{{ $evaluation->trial_offer_plan_id ? $evaluation->trialOffer->name : 'Prueba histórica · condiciones originales' }}</strong></p>
    <p>Finaliza el {{ $evaluation->trial_ends_at->timezone(config('acerca.timezone'))->format('d/m/Y H:i') }}. Cambiar la oferta evaluada no reinicia los 30 días ni cambia el plan futuro.</p>
    @foreach($errors->get('trial_offer_plan_id') as $capacityError)<p class="field-error" role="alert">{{ $capacityError }}</p>@endforeach
    @include('admin.saas.trial-solutions', ['rows' => $evaluation->solutions])
    @if($canChange && $evaluation->trial_offer_plan_id && $evaluation->trial_ends_at->isFuture())
        <details><summary>Cambiar explícitamente la oferta que estoy probando</summary>
            <p>Se conservarán tus datos e historial. El cambio sólo se permitirá si tus recursos activos caben en la nueva oferta. No se eliminarán ni desactivarán automáticamente.</p>
            <form method="POST" action="{{ $evaluationAction }}">@csrf
                <input type="hidden" name="revision" value="{{ $evaluation->trial_offer_revision }}">
                @include('admin.commercial.plan-select', ['selectorPlans' => $evaluationOffers, 'selectorName' => 'trial_offer_plan_id', 'selectorTitle' => 'Oferta que probará durante 30 días', 'selectedPlanId' => old('trial_offer_plan_id', $evaluation->trial_offer_plan_id)])
                <label>Motivo <input name="reason" required maxlength="500"></label>
                <label><input type="checkbox" name="confirm" value="1" required> Confirmo cambiar las herramientas en evaluación. El vencimiento y el plan futuro no cambian.</label>
                <button type="submit">Cambiar oferta en evaluación</button>
            </form>
        </details>
    @endif
</section>
