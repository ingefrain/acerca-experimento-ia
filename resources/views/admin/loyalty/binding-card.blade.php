@php($recovery = $item->operation === 'recovery' || (!$item->operation && $item->matchedCustomer))
<article class="card request-card binding-admin-card">
<div class="request-card-heading"><h3>{{ $item->proposed_name }}</h3><span class="request-state {{ $recovery ? 'request-state-pending' : 'request-state-approved' }}">{{ $recovery ? 'Recuperación' : 'Alta nueva' }}</span></div>
<p>Nombre propuesto · Solicitud #{{ $item->id }}</p>
<p>{{ $item->status === 'authorized' ? 'Autorizada · pendiente de canje' : 'En espera' }} · {{ max(0, (int) ceil(now()->diffInSeconds($item->expires_at, false) / 60)) }} min restantes</p>
@if($item->status === 'pending')
@if(!$recovery || auth()->user()->can('manageState', $item->matchedCustomer))
<form data-submit-local data-binding-confirm method="POST" action="{{ route('admin.loyalty.bindings.resolve', ['id' => $item->id, 'organization_id' => $organization->id]) }}">@csrf
<p>Verifica que la solicitud corresponda a la persona que estás atendiendo antes de confirmar.</p>
@if($recovery)<div class="binding-alert">Darás acceso a su tarjeta actual. Al completar la vinculación se revocarán los accesos anteriores. No se sumarán visitas.</div><input type="hidden" name="recovery" value="1">@endif
<input type="hidden" name="decision" value="authorized">
<div class="binding-decision-actions">
<button type="submit" name="confirmed" value="1" class="btn binding-primary">Confirmar</button>
<button type="submit" name="decision" value="rejected" class="btn binding-reject">Rechazar</button>
</div>
</form>
@else<p class="binding-alert">Requiere administrador de organización.</p>@endif
@endif
</article>
