@props(['step', 'current' => false, 'open' => false])
<details {{ $attributes }} class="wizard-step {{ $step['done'] ? 'is-complete' : ($step['warning'] ? 'is-warning' : ($current ? 'is-current' : '')) }}" @if($open || $current) open @endif>
<summary><span class="wizard-marker" aria-hidden="true">{{ $step['done'] ? '✓' : ($step['warning'] ? '!' : ($current ? '●' : '○')) }}</span><strong>{{ $step['label'] }}</strong><span class="wizard-state">{{ $step['done'] ? 'Completo' : ($step['warning'] ? 'Revisar' : 'Pendiente') }}</span></summary>
<div class="wizard-content"><p class="muted">{{ $step['hint'] }}</p>
<ul class="wizard-checks">@foreach($step['items'] as $item)<li><span aria-hidden="true">{{ $item['done'] ? '✓' : '○' }}</span> {{ $item['label'] }} <span class="sr-only">{{ $item['done'] ? 'Completo' : 'Pendiente' }}</span></li>@endforeach</ul>
{{ $slot }}
</div></details>
