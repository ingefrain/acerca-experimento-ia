@if($subscription->cancel_at_period_end)
<div class="card"><h3>Cancelación programada</h3><p>Fecha efectiva: {{ ($subscription->ends_at ?? $subscription->paid_through)?->setTimezone(config('acerca.timezone'))->format('d/m/Y H:i') ?? 'Pendiente de confirmar' }}</p><p>Tu suscripción seguirá activa hasta el final del periodo ya pagado. Después no se renovará.</p></div>
@elseif(auth()->user()->is_super_admin || app(\App\Tenancy\OrganizationContext::class)->role==='organization_admin')
<form class="card" method="POST" action="{{ route('admin.subscription-cancellation', $subscription) }}" data-confirm="¿Cancelar al finalizar el periodo contratado? No se realiza un reembolso automático.">
@formStart('cancel-subscription-'.$subscription->id) @csrf
<h3>Cancelar renovación</h3><p>Tu suscripción seguirá activa hasta el final del periodo ya pagado. Después no se renovará.</p>
<label><input name="confirm" type="checkbox" value="1" required @fieldAttributes('confirm', false)> Deseo cancelar al finalizar mi suscripción</label>@fieldError('confirm')
@error('cancellation')<p class="field-error">{{ $message }}</p>@enderror
<button type="submit" class="btn-secondary">Confirmar cancelación al finalizar</button></form>
@endif
