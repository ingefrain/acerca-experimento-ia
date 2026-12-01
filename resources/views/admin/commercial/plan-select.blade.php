@php
    $selectedPlanId = (string) ($selectedPlanId ?? '');
    $selectedOffer = $selectorPlans->first(fn ($item) => (string) $item->id === $selectedPlanId);
    $presenter = app(\App\Services\CommercialPlanPresentation::class);
    $planLabel = fn ($offer) => $presenter->optionLabel($offer);
    $selectedFeatures = $selectedOffer ? $presenter->features($selectedOffer) : [];
@endphp
<div class="commercial-plan-select" data-commercial-plan-select>
    <label>{{ $selectorTitle }}
        <select name="{{ $selectorName }}" @required($selectorRequired ?? true)>
            <option value="" @selected(!$selectedOffer)>Selecciona un plan</option>
            @foreach($selectorPlans as $offer)
                @php($features = $presenter->features($offer))
                <option value="{{ $offer->id }}" data-plan-option-label="{{ $planLabel($offer) }}" data-plan-summary="{{ $presenter->summary($offer) }}" data-plan-features="{{ json_encode($features, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) }}" @selected((string) $offer->id === $selectedPlanId)>{{ $planLabel($offer) }}</option>
            @endforeach
        </select>
        @error($selectorName)<span class="field-error" role="alert">{{ $message }}</span>@enderror
    </label>
    <div class="commercial-plan-inclusions" data-plan-inclusions @if(!$selectedOffer) hidden @endif aria-live="polite" aria-atomic="true">
        <strong class="commercial-plan-inclusions-title">Incluye</strong>
        <ul data-plan-feature-list>
            @forelse($selectedFeatures as $feature)
                <li><span class="commercial-plan-check" aria-hidden="true">✓</span><span class="commercial-plan-feature-copy"><strong>{{ $feature['name'] }}</strong>@if($feature['details'])<span class="commercial-plan-feature-details">{{ implode(' · ', $feature['details']) }}</span>@endif</span></li>
            @empty
                @if($selectedOffer)<li class="commercial-plan-empty">Sin servicios configurados.</li>@endif
            @endforelse
        </ul>
    </div>
    <p class="commercial-plan-summary" data-plan-summary aria-live="polite" aria-atomic="true" @if(!$selectedOffer) hidden @endif>{{ $selectedOffer ? $presenter->summary($selectedOffer) : '' }}</p>
</div>
@once
@push('public-link-styles')<link rel="stylesheet" href="{{ asset('assets/admin/plan-selection.css') }}?v={{ filemtime(public_path('assets/admin/plan-selection.css')) }}">@endpush
@push('scripts')<script src="{{ asset('assets/admin/plan-selection.js') }}?v={{ filemtime(public_path('assets/admin/plan-selection.js')) }}" defer></script>@endpush
@endonce
