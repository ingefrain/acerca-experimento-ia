<section class="card ops-anchor" id="client-notes"><h2>Notas internas</h2><p class="muted">Sólo visibles para el equipo ACERCA.</p>
@if($organization->notes)<div class="ops-row"><strong>Nota general existente</strong><p class="ops-note">{{ $organization->notes }}</p><small>Se conserva sin atribuirle un autor histórico.</small></div>@endif
@can('internal')<form method="POST" action="{{ route('admin.operations.notes.store',$organization) }}">
@formStart(hash('sha256', (route('admin.operations.notes.store',$organization)).'|resources/views/admin/operations/client-history.blade.php:0'))
<p class="form-required-note">* Campos obligatorios. Los demás son opcionales.</p>
@csrf<label for="client-note">Añadir nota<textarea id="client-note" name="note" maxlength="5000" required @fieldAttributes('note', true)>{{ $formState->old('note', '') }}</textarea>@fieldError('note')</label><button type="submit">Guardar nota interna</button></form>@endcan
@forelse($notes as $note)<article class="ops-row">@if($event = $note->trialOfferEvent())
<strong>{{ $event['before'] === null ? 'Oferta inicial de evaluación' : 'Cambio de oferta en evaluación' }}</strong>
<p class="muted">Evento automático comercial · La evidencia original se conserva.</p>
@foreach(['before' => 'Oferta anterior', 'after' => 'Oferta nueva'] as $side => $label)
@if(is_array($event[$side] ?? null))
<p><strong>{{ $label }}</strong>@if(isset($event[$side]['name'])) · {{ $event[$side]['name'] }}@endif</p>
<ul>@foreach($event[$side]['solutions'] ?? [] as $solution)
<li>{{ $solution['solution_name_snapshot'] ?? 'Solución' }}
@foreach($solution['limits'] ?? [] as $metric => $capacity)
@if(isset(['staff_count'=>'Profesionales','active_customers'=>'Consumidores activos','active_product_sheets'=>'Fichas activas','menu_views_monthly'=>'Visualizaciones mensuales'][$metric]))
 · {{ ['staff_count'=>'Profesionales','active_customers'=>'Consumidores activos','active_product_sheets'=>'Fichas activas','menu_views_monthly'=>'Visualizaciones mensuales'][$metric] }}: {{ $capacity === null ? 'Sin límite contractual' : $capacity }}
@endif
@endforeach</li>
@endforeach</ul>
@endif
@endforeach
@if(is_string($event['reason'] ?? null))<p>Motivo: {{ $event['reason'] }}</p>@endif
@else<p class="ops-note">{{ $note->note }}</p>@endif<small>{{ $note->author?->name ?? 'Usuario retirado' }} · {{ $note->created_at->setTimezone(config('acerca.timezone'))->format('d/m/Y H:i') }}</small></article>@empty<p class="muted">Todavía no hay entradas de seguimiento.</p>@endforelse{{ $notes->links() }}</section>
<section class="card ops-anchor" id="client-followups"><h2>Seguimientos</h2>@can('internal')<form method="POST" action="{{ route('admin.operations.followups.store',$organization) }}">
@formStart(hash('sha256', (route('admin.operations.followups.store',$organization)).'|resources/views/admin/operations/client-history.blade.php:1'))
<p class="form-required-note">* Campos obligatorios. Los demás son opcionales.</p>
@csrf<div class="grid"><label>Fecha próxima * <input type="date" name="due_date" required value="{{ $formState->old('due_date') }}" @fieldAttributes('due_date', false)>@fieldError('due_date')</label><label>Qué hay que hacer<textarea name="note" maxlength="2000" required @fieldAttributes('note', false)>{{ $formState->old('note', '') }}</textarea>@fieldError('note')</label></div><button type="submit">Programar seguimiento</button></form>@endcan
@forelse($followups as $followup)@include('admin.operations.followup-row',['showOrganization'=>false])@empty<p class="muted">No hay seguimientos pendientes.</p>@endforelse{{ $followups->links() }}</section>
