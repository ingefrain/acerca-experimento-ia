<p>Modalidad: <strong>{{ $subscription->billing_mode === 'automatic' ? 'Automática' : 'Manual' }}</strong>
@if($subscription->provider) · {{ $subscription->provider }} ({{ $subscription->provider_environment }}) · {{ $subscription->provider_status ?? 'Pendiente' }}@endif</p>
@if($subscription->billing_mode === 'automatic')
<p>Última sincronización: {{ $subscription->last_synced_at?->setTimezone(config('acerca.timezone'))->format('d/m/Y H:i') ?? 'Pendiente' }}<br>
Pagado hasta: {{ $subscription->paid_through?->setTimezone(config('acerca.timezone'))->format('d/m/Y H:i') ?? 'Sin pago confirmado' }}
@if($subscription->cancel_at_period_end)<br>Cancelación al terminar el periodo pagado.@endif</p>
@endif
