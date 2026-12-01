@extends('layouts.admin')
@section('title', 'Tarjeta de fidelización')
@section('subtitle', 'Fidelización')
@section('styles')<link rel="stylesheet" href="{{ asset('assets/admin/loyalty.css') }}">@endsection
@section('content')
<div class="loyalty-customer-page">
<div class="page-intro loyalty-customer-heading"><div><h2>{{ $customer->name }}</h2><p>{{ $customer->phone_normalized }} · {{ $organization->name }}</p><a class="btn btn-secondary loyalty-change-customer" href="{{ route('admin.loyalty.index', ['organization_id' => $organization->id]) }}">Seleccionar otro cliente</a></div><div class="loyalty-heading-actions">@include('admin.loyalty.navigation')<a class="btn btn-secondary loyalty-share-open" href="#loyalty-share" data-loyalty-share-open aria-label="Compartir tarjeta y QR" title="Compartir tarjeta y QR"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true" focusable="false"><path d="M3 3h6v6H3zM15 3h6v6h-6zM3 15h6v6H3zM15 15h3v3h-3zM18 18h3v3h-3zM15 21v-3M21 15h-3" /></svg></a></div></div>
@include('admin.loyalty.share')
@foreach(['program', 'reward', 'idempotency_key', 'visit', 'void_reason', 'confirmed_visit_id', 'customer', 'capacity'] as $field)
    @foreach($errors->get($field) as $message)<x-admin.alert variant="error">{{ $message }}</x-admin.alert>@endforeach
@endforeach
@if(!$customer->is_active)
<x-admin.alert variant="info">Consumidor inactivo. Su historial y recompensas se conservan; reactívalo para registrar visitas o canjear.</x-admin.alert>
@endif
@can('manageState', $customer)@include('admin.loyalty.customer-state', ['stateCustomer' => $customer])@endcan
@if(!$program)
<div class="card"><x-admin.alert variant="info">Completa la configuración del programa antes de registrar visitas.</x-admin.alert></div>
@else
@php
    $count = $card?->visits_count ?? 0;
    $total = $card?->visits_required ?? $program->visits_required;
    $completed = $count === $total;
    $scheme = $card?->scheme_snapshot ?? ['name' => $program->name, 'primary_color' => $program->primary_color];
    $milestones = $card ? collect($scheme['milestones'] ?? [])->map(fn ($row) => (object) $row) : $program->milestones;
    $next = ($completed ? $program->milestones : $milestones)->sortBy('position')->first(fn ($item) => $item->position > ($completed ? 0 : $count));
    $feedback = session('loyalty_visit');
    $feedback = is_array($feedback) && ($feedback['customer_id'] ?? null) === $customer->id && ($feedback['card_id'] ?? null) === $card?->id ? $feedback : null;
@endphp
<section class="loyalty-preview loyalty-live-card" style="--loyalty-color: {{ $scheme['primary_color'] }}" data-loyalty-card>
    <div class="loyalty-eyebrow">Ciclo {{ $card?->cycle ?? 1 }} · Esquema {{ $card?->scheme_version ?? $program->scheme_version }}</div><h2>{{ $scheme['name'] }}</h2><p class="loyalty-business-name">{{ $organization->name }}</p>
    <div class="loyalty-preview-meta"><strong>Tus visitas</strong><span>{{ $count }} / {{ $total }}</span></div>
    <div class="loyalty-circles" aria-label="{{ $count }} de {{ $total }} visitas">
    @for($position = 1; $position <= $total; $position++)
        @php($milestone = $milestones->firstWhere('position', $position))
        <span class="loyalty-circle {{ $position <= $count ? 'is-visited' : '' }} {{ $milestone ? 'is-reward' : '' }}" @if($feedback && $feedback['position'] === $position) data-new-visit @endif title="Visita {{ $position }}{{ $milestone ? ': '.$milestone->description : '' }}" aria-label="Visita {{ $position }}{{ $position <= $count ? ' registrada' : ' pendiente' }}{{ $milestone ? ', con recompensa' : '' }}">{{ $milestone ? '★' : $position }}</span>
    @endfor
    </div>
    @if($completed)<p class="loyalty-cycle-completed"><strong>Ciclo completado.</strong> La próxima visita inicia el ciclo {{ $card->cycle + 1 }}.</p>@endif
    <div class="loyalty-next-reward"><span><x-admin.icon name="sparkles" size="24" /></span><p>Próxima recompensa{{ $completed ? ' del siguiente ciclo' : '' }}: <strong>{{ $next ? 'visita '.$next->position.' · '.$next->description : 'Sin hitos pendientes.' }}</strong></p></div>
    @can('create', \App\Models\LoyaltyVisit::class)
    @if($customer->is_active)
    <form method="POST" action="{{ route('admin.loyalty.visits.store', [$customer->id, 'organization_id' => $organization->id]) }}" class="loyalty-visit-action">
        @formStart('loyalty-visit') @csrf
        <input type="hidden" name="idempotency_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
        <button type="submit">{{ $completed ? 'Registrar visita e iniciar siguiente ciclo' : 'Registrar nueva visita' }}</button>
    </form>
    @endif
    @endcan
</section>
@if($feedback && $voidableVisit && ($feedback['visit_id'] ?? null) === $voidableVisit->id)
<div class="loyalty-undo-notice" role="status" data-loyalty-undo><span>Visita registrada.</span><a class="btn btn-secondary" href="#loyalty-void-confirmation" data-void-open>Deshacer</a></div>
@endif
<section class="card loyalty-pending-rewards"><h2>Recompensas pendientes</h2><p class="muted">Obtener una recompensa y canjearla son acciones independientes.</p>
    @forelse($pendingRewards as $reward)
    <article class="loyalty-reward-item">
        <span class="loyalty-item-icon" aria-hidden="true">★</span>
        <div><strong>{{ $reward->description_snapshot }}</strong><p class="muted">Ciclo {{ $reward->card->cycle }} · Visita {{ $reward->position }} · {{ $reward->earned_at->setTimezone(config('acerca.timezone'))->format('d/m/Y H:i') }}</p></div>
        @can('update', $reward)
        @if($customer->is_active)
        <form method="POST" action="{{ route('admin.loyalty.rewards.redeem', [$customer->id, $reward->id, 'organization_id' => $organization->id]) }}">
            @csrf <input type="hidden" name="idempotency_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}"><button type="submit" aria-label="Canjear {{ $reward->description_snapshot }}">Canjear</button>
        </form>
        @endif
        @endcan
    </article>
    @empty<p class="muted">No hay recompensas pendientes.</p>@endforelse
    {{ $pendingRewards->links('admin.partials.pagination') }}
</section>
@if($feedback && ($feedback['reward'] || $feedback['completed']))
<dialog class="loyalty-celebration" id="loyalty-celebration" aria-labelledby="loyalty-celebration-title" aria-describedby="loyalty-celebration-description" data-completed="{{ $feedback['completed'] ? 'true' : 'false' }}">
    <span class="loyalty-celebration-icon" aria-hidden="true">★</span>
    <h2 id="loyalty-celebration-title">¡Felicidades!</h2>
    <div id="loyalty-celebration-description">
        @if($feedback['completed'])<p><strong>Completaste tu tarjeta.</strong></p>@endif
        @if($feedback['reward'])<p>Has obtenido:</p><p class="loyalty-earned-description">{{ $feedback['reward'] }}</p><p>La recompensa ya está disponible para canje.</p>@endif
        @if($feedback['completed'])<p>La siguiente visita comenzará un nuevo ciclo. Tus recompensas pendientes se conservan.</p>@endif
    </div>
    <form method="dialog"><button autofocus>Continuar</button></form>
</dialog>
@endif
@endif
<section class="card loyalty-history"><h2>Historial de visitas</h2>
    @forelse($history as $visit)
    <article class="loyalty-history-row">
        <span class="loyalty-history-icon"><x-admin.icon name="calendar" size="18" /></span><div>
        <strong>Ciclo {{ $visit->card->cycle }} · Visita {{ $visit->position }}{{ $visit->voided_at ? ' · Anulada' : '' }}</strong>
        <p>{{ $visit->visited_at->setTimezone(config('acerca.timezone'))->format('d/m/Y H:i') }} · {{ $visit->recordedBy?->name ?? 'Usuario no disponible' }}</p>
        @if($visit->voided_at)<p class="loyalty-void-details">Anulada el {{ $visit->voided_at->setTimezone(config('acerca.timezone'))->format('d/m/Y H:i') }} por {{ $visit->voidedBy?->name ?? 'Usuario no disponible' }} · {{ $visit->void_reason }}</p>@endif
        @if($visit->reward)<p class="loyalty-history-reward">Recompensa: {{ $visit->reward->description_snapshot }} · {{ $visit->reward->invalidated_at ? 'Invalidada por anulación' : ($visit->reward->redeemed_at ? 'Canjeada el '.$visit->reward->redeemed_at->setTimezone(config('acerca.timezone'))->format('d/m/Y H:i').' por '.($visit->reward->redeemedBy?->name ?? 'Usuario no disponible') : 'Pendiente de canje') }}</p>@endif
        </div>
        @if($voidableVisit?->id === $visit->id)<a class="btn btn-secondary loyalty-void-history-action" href="#loyalty-void-confirmation" data-void-open aria-label="Anular visita {{ $visit->position }} del ciclo {{ $visit->card->cycle }}">Anular</a>@endif
    </article>
    @empty<p class="muted">Todavía no hay visitas registradas.</p>@endforelse
    {{ $history->links('admin.partials.pagination') }}
</section>
@php($recent = session('loyalty_recent_visit'))
@if(is_array($recent) && ($recent['customer_id'] ?? null) === $customer->id && ($recent['organization_id'] ?? null) === $organization->id)
<dialog class="loyalty-celebration loyalty-operation-dialog" id="loyalty-recent-confirmation" aria-labelledby="loyalty-recent-title" data-auto-open open>
    <h2 id="loyalty-recent-title">¿Registrar otra visita?</h2>
    <p>Este cliente ya tiene una visita registrada recientemente. ¿Deseas registrar otra?</p>
    <form method="POST" action="{{ route('admin.loyalty.visits.store', [$customer->id, 'organization_id' => $organization->id]) }}">
        @formStart('loyalty-visit') @csrf
        <input type="hidden" name="idempotency_key" value="{{ $recent['idempotency_key'] }}">
        <input type="hidden" name="confirmed_visit_id" value="{{ $recent['confirmed_visit_id'] }}">
        <div class="loyalty-dialog-actions"><a class="btn btn-secondary" data-dialog-cancel href="{{ route('admin.loyalty.customers.show', [$customer->id, 'organization_id' => $organization->id]) }}">Cancelar</a><button type="submit">Registrar otra visita</button></div>
    </form>
</dialog>
@endif
@if($voidableVisit)
<dialog class="loyalty-celebration loyalty-operation-dialog" id="loyalty-void-confirmation" aria-labelledby="loyalty-void-title">
    <h2 id="loyalty-void-title">Anular última visita</h2>
    <p>Se corregirá el progreso de la tarjeta y se invalidará cualquier recompensa pendiente de esta visita. El registro permanecerá en el historial.</p>
    <form method="POST" action="{{ route('admin.loyalty.visits.void', [$customer->id, $voidableVisit->id, 'organization_id' => $organization->id]) }}">
        @formStart('loyalty-void') @csrf
        <label for="loyalty-void-reason">Motivo de anulación</label>
        <textarea id="loyalty-void-reason" name="void_reason" required maxlength="500" rows="3">{{ old('void_reason') }}</textarea>
        <div class="loyalty-dialog-actions"><a class="btn btn-secondary" data-dialog-cancel href="{{ route('admin.loyalty.customers.show', [$customer->id, 'organization_id' => $organization->id]) }}">Cancelar</a><button type="submit">Confirmar anulación</button></div>
    </form>
</dialog>
@endif
</div>

@can('manageState', $customer)
<section class="card"><h2>Accesos de navegadores</h2>
@foreach(\App\Models\LoyaltyConsumerDevice::where('organization_id',$customer->organization_id)->where('loyalty_customer_id',$customer->id)->latest('id')->limit(10)->get() as $device)
<p>Acceso #{{ $device->id }} · {{ $device->revoked_at ? 'Revocado' : ($device->expires_at->isPast() ? 'Vencido' : 'Vigente') }} · {{ $device->expires_at->format('d/m/Y') }}</p>
@if(!$historicalReadOnly && !$device->revoked_at)<details><summary>Revocar acceso</summary><form method="POST" action="{{ route('admin.loyalty.devices.revoke',['customer'=>$customer->id,'device'=>$device->id,'organization_id'=>$customer->organization_id]) }}">@csrf<p>La tarjeta, visitas y recompensas se conservarán.</p><button class="btn btn-secondary" name="confirmed" value="1">Confirmar revocación</button></form></details>@endif
@endforeach</section>
@endcan

@endsection
@push('scripts')<script src="{{ asset('assets/admin/loyalty.js') }}" defer></script>@endpush
