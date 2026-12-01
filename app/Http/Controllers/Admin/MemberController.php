<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreMemberRequest;
use App\Http\Requests\UpdateMemberRequest;
use App\Models\Organization;
use App\Models\User;
use App\Services\AccountActivationService;
use App\Services\AgendaTransaction;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\ValidationException;

class MemberController extends Controller
{
    public const ROLES = ['organization_admin' => 'Administrador', 'organization_editor' => 'Editor', 'organization_viewer' => 'Lectura'];

    public function index(Request $request, Organization $organization)
    {
        return view('admin.saas.members', [
            'organization' => $organization, 'members' => $organization->users()->with('latestActivation')->orderBy('name')->get(),
            'assignableUsers' => $request->user()->can('commercial-action', 'admin.members.store') ? User::where('is_super_admin', false)->whereNull('internal_role')->where('activation_pending', false)->orderBy('email')->get() : collect(),
        ]);
    }

    public function store(StoreMemberRequest $request, Organization $organization, AgendaTransaction $transaction, AccountActivationService $activation)
    {
        $existing = $request->filled('user_id');
        abort_if($existing && ! $request->user()->can('commercial-action', 'admin.members.store'), 403);
        $data = $request->validated();
        $link = $transaction->run($organization->id, function () use ($organization, $data, $existing, $activation, $request) {
            if (! $existing) {
                [, $link] = $activation->createMember($organization, $data, $data['role'], $request->user()->id);

                return $link;
            }
            $user = User::whereKey($data['user_id'])->lockForUpdate()->firstOrFail();
            abort_if($user->is_super_admin || $user->internal_role !== null || $user->activation_pending, 422, 'Sólo se pueden vincular cuentas cliente ya activadas.');
            if ($organization->users()->whereKey($user->id)->exists()) {
                throw ValidationException::withMessages(['email' => 'El usuario ya pertenece a este negocio.']);
            }
            $organization->users()->attach($user, ['role' => $data['role'], 'is_active' => $data['is_active'] ?? true]);

            return null;
        });

        return back()->with('status', $existing ? 'Acceso asignado.' : 'Usuario creado. Su contraseña se definirá mediante activación.')
            ->with('activation_link', $link ? Crypt::encryptString($link) : null);
    }

    public function update(UpdateMemberRequest $request, Organization $organization, int $member, AgendaTransaction $transaction, AccountActivationService $activation)
    {
        $data = $request->validated();
        $transaction->run($organization->id, function () use ($organization, $member, $data, $request, $activation) {
            User::whereKey($member)->lockForUpdate()->firstOrFail();
            $user = $organization->users()->findOrFail($member);
            $this->protect($request, $organization, $user, $data['role'] !== 'organization_admin' || ! $data['is_active']);
            if (! $data['is_active'] || $user->pivot->role !== $data['role']) {
                $activation->revoke($user);
            }
            $organization->users()->updateExistingPivot($member, $data);
        });

        return back()->with('status', 'Acceso actualizado. Si cambiaste un rol pendiente, genera un enlace nuevo.');
    }

    public function destroy(Request $request, Organization $organization, int $member, AgendaTransaction $transaction, AccountActivationService $activation)
    {
        $transaction->run($organization->id, function () use ($request, $organization, $member, $activation) {
            $user = $organization->users()->findOrFail($member);
            $this->protect($request, $organization, $user, true);
            $activation->revoke($user);
            $organization->users()->detach($member);
        });

        return back()->with('status', 'Acceso retirado de esta organización.');
    }

    public function activation(Request $request, Organization $organization, int $member, AgendaTransaction $transaction, AccountActivationService $activation)
    {
        $link = $transaction->run($organization->id, function () use ($request, $organization, $member, $activation) {
            $user = $organization->users()->findOrFail($member);
            abort_if(! $request->user()->can('commercial-action', 'admin.members.activation') && $user->pivot->role === 'organization_admin', 403);

            return $activation->issue($organization, $user, $request->user()->id);
        });

        return back()->with('status', 'Enlace generado. El anterior ya no funciona.')
            ->with('activation_link', Crypt::encryptString($link));
    }

    private function protect(Request $request, Organization $organization, User $user, bool $removingAdmin): void
    {
        abort_if($user->id === $request->user()->id, 422, 'No puedes cambiar tu propio acceso.');
        abort_if(! $request->user()->is_super_admin && $user->pivot->role === 'organization_admin', 403);
        if ($removingAdmin && $user->pivot->is_active && $user->pivot->role === 'organization_admin'
            && $organization->users()->wherePivot('is_active', true)->wherePivot('role', 'organization_admin')->count() <= 1) {
            throw ValidationException::withMessages(['role' => 'Conserva al menos un administrador activo del negocio.']);
        }
    }
}
