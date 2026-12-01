<article class="ops-row">
@if(isset($showOrganization) && $showOrganization)<h3><a href="{{ route('admin.organizations.show',[$followup->organization_id,'section'=>'followup']) }}#client-followups">{{ $followup->organization->name }}</a></h3>@endif
<span class="badge {{ $followup->completed_at ? 'health-healthy' : ($followup->due_date->toDateString() < now(config('acerca.timezone'))->toDateString() ? 'charge-overdue' : 'charge-pending') }}">{{ $followup->completed_at ? 'Completado' : 'Pendiente' }}</span>
<strong>{{ $followup->due_date->format('d/m/Y') }}</strong><p>{{ $followup->note }}</p>
<p class="ops-meta">Creó {{ $followup->author?->name ?? 'Usuario retirado' }} · {{ $followup->created_at->setTimezone(config('acerca.timezone'))->format('d/m/Y H:i') }}</p>
@if($followup->completed_at)<p class="ops-meta">Completó {{ $followup->completedBy?->name ?? 'Usuario retirado' }} · {{ $followup->completed_at->setTimezone(config('acerca.timezone'))->format('d/m/Y H:i') }}</p>
@else@can('internal')<form method="POST" action="{{ route('admin.operations.followups.complete',[$followup->organization_id,$followup]) }}">
@formStart(hash('sha256', (route('admin.operations.followups.complete',[$followup->organization_id,$followup])).'|resources/views/admin/operations/followup-row.blade.php:0'))
@csrf @method('PATCH')<button class="btn btn-secondary">Marcar completado</button></form>@endcan@endif
</article>
