<section class="card" ><div class="section-heading"><h2>Acceso del cliente</h2><a class="btn btn-secondary" href="{{ route('admin.members.index',$organization) }}">Administrar usuarios</a></div>
@forelse($organization->users as $member)
<div class="attention-row"><div><strong>{{ $member->name }}</strong><small class="url">{{ $member->email }} · {{ \App\Http\Controllers\Admin\MemberController::ROLES[$member->pivot->role] ?? 'Sin rol' }}</small><small>{{ $member->pivot->is_active ? 'Acceso activo' : 'Acceso inactivo' }} · {{ $member->activation_pending ? 'Pendiente de activar' : 'Cuenta activada' }}</small>
@if($member->latestActivation)<small>Enlace {{ $member->latestActivation->used_at ? 'utilizado' : ($member->latestActivation->revoked_at ? 'revocado' : ($member->latestActivation->expires_at->isPast() ? 'vencido' : 'vigente')) }} · vence {{ $member->latestActivation->expires_at->setTimezone(config('acerca.timezone'))->format('d/m/Y H:i') }}</small>@endif
</div>
@if($member->activation_pending && $member->pivot->is_active && $organization->is_active && $member->is_active)<form method="POST" action="{{ route('admin.members.activation',[$organization,$member->id]) }}">
@formStart(hash('sha256', (route('admin.members.activation',[$organization,$member->id])).'|resources/views/admin/onboarding/client-readiness.blade.php:0'))
@csrf<button class="btn btn-secondary" type="submit">{{ $member->latestActivation ? 'Regenerar activación' : 'Crear activación' }}</button></form>@endif
</div>
@empty<p>Sin usuarios. Crea un administrador para entregar acceso al cliente.</p>@endforelse
<p class="muted">{{ config('notifications.email_enabled') && config('mail.default')==='smtp' ? 'Al generar o regenerar el enlace se solicita también su envío por email. La entrega depende del worker y SMTP; aquí no se confirma recepción.' : 'Correo de activación desactivado. Comparte el enlace manualmente.' }}</p>
</section>

