<?php

namespace App\Attendance;

use App\Models\EmployeeAccessGrant;
use App\Models\Organization;
use App\Models\User;
use App\Policies\EmployeeAccessPolicy;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class EmployeeAccess
{
    public function eligible(User $user): Builder
    {
        return EmployeeAccessGrant::query()->where('user_id', $user->id)
            ->whereIn('organization_id', EmployeeAccessFeature::organizations())
            ->whereIn('status', ['pending_acceptance', 'active', 'historical'])
            ->whereHas('organization', fn ($query) => $query->where('is_active', true));
    }

    public function hasAccess(User $user): bool
    {
        // No query against new tables when disabled or before migration.
        return EmployeeAccessFeature::enabled() && $user->is_active && ! $user->activation_pending
            && $this->eligible($user)->exists();
    }

    public function hasAdministration(User $user): bool
    {
        return $user->is_active && ! $user->activation_pending && ($user->is_super_admin || $user->isCommercialExecutive()
            || $user->organizations()->withoutGlobalScope('tenant')->wherePivot('is_active', true)
                ->wherePivotIn('role', ['organization_admin', 'organization_editor', 'organization_viewer'])->exists());
    }

    public function personalLanding(User $user): bool
    {
        return $this->hasAccess($user) && ! $this->hasAdministration($user);
    }

    public function canManage(User $user, ?Organization $organization): bool
    {
        return app(EmployeeAccessPolicy::class)->manage($user, $organization);
    }

    public function candidates(int $organizationId): Builder
    {
        // Prior acceptance is proven by an event, even when a new cycle clears accepted_at.
        return User::query()->where('is_active', true)->where('activation_pending', false)
            ->where(function ($query) use ($organizationId) {
                $query->whereExists(fn ($membership) => $membership->selectRaw('1')->from('organization_user')
                    ->whereColumn('organization_user.user_id', 'users.id')->where('organization_id', $organizationId)
                    ->where('is_active', true))
                    ->orWhereExists(fn ($accepted) => $accepted->selectRaw('1')->from('employee_access_grants as eag')
                        ->join('employee_access_events as eae', 'eae.grant_id', '=', 'eag.id')
                        ->whereColumn('eag.user_id', 'users.id')->where('eag.organization_id', $organizationId)
                        ->whereColumn('eae.organization_id', 'eag.organization_id')->where('eae.reason_code', 'holder_accepted'));
                if (\App\Identity\IdentitySupport::enabled()) {
                    $query->orWhereExists(fn ($invited) => $invited->selectRaw('1')->from('employee_access_identifiers as eai')
                        ->join('employee_access_invitations as inv','inv.identifier_id','=','eai.id')
                        ->whereColumn('eai.user_id','users.id')->where('eai.organization_id',$organizationId)
                        ->whereColumn('inv.organization_id','eai.organization_id')->whereColumn('inv.consumed_by','users.id')
                        ->where('inv.status','consumed'));
                }
            });
    }

    private function transaction(int $organizationId, User $actor, bool $management, Closure $callback): mixed
    {
        abort_unless(EmployeeAccessFeature::allows($organizationId), 404);
        return DB::transaction(function () use ($organizationId, $actor, $management, $callback) {
            $organization = Organization::withoutGlobalScope('tenant')->whereKey($organizationId)->lockForUpdate()->firstOrFail();
            $actor = User::whereKey($actor->id)->lockForUpdate()->firstOrFail();
            abort_unless($actor->is_active && ! $actor->activation_pending && $organization->is_active, 403);
            if ($management) {
                DB::table('organization_user')->where('organization_id', $organizationId)->where('user_id', $actor->id)->lockForUpdate()->first();
                DB::table('employee_access_managers')->where('organization_id', $organizationId)->where('user_id', $actor->id)->lockForUpdate()->first();
                abort_unless($this->canManage($actor, $organization), 403);
            }
            return $callback($actor, $organization);
        }, 3);
    }

    public function propose(User $actor, int $organizationId, int $userId): EmployeeAccessGrant
    {
        return $this->transaction($organizationId, $actor, true, function (User $actor) use ($organizationId, $userId) {
            User::whereKey($userId)->lockForUpdate()->firstOrFail();
            $target = $this->candidates($organizationId)->whereKey($userId)->firstOrFail();
            if (EmployeeAccessGrant::where('organization_id', $organizationId)->where('user_id', $target->id)->exists()) {
                throw ValidationException::withMessages(['user_id' => 'La cuenta ya tiene una concesión. Gestiona su estado en la lista.']);
            }
            $grant = new EmployeeAccessGrant;
            $grant->forceFill(['organization_id' => $organizationId, 'user_id' => $target->id,
                'created_by' => $actor->id, 'revision' => 0]);
            return $this->record($grant, $actor, 'pending_acceptance', 'manager_proposed');
        });
    }

    public function change(User $actor, int $organizationId, int $grantId, int $revision, string $status): EmployeeAccessGrant
    {
        return $this->transaction($organizationId, $actor, true, function (User $actor) use ($organizationId, $grantId, $revision, $status) {
            $subject = EmployeeAccessGrant::where('organization_id', $organizationId)->whereKey($grantId)->value('user_id');
            User::whereKey($subject)->lockForUpdate()->firstOrFail();
            $grant = EmployeeAccessGrant::where('organization_id', $organizationId)->whereKey($grantId)->lockForUpdate()->firstOrFail();
            $this->revision($grant, $revision);
            $allowed = match ($grant->status) {
                'pending_acceptance' => ['withdrawn', 'security_revoked'],
                'active' => ['historical', 'withdrawn', 'security_revoked'],
                'historical' => ['pending_acceptance', 'withdrawn', 'security_revoked'],
                'withdrawn', 'security_revoked' => ['pending_acceptance'],
                default => [],
            };
            if (! in_array($status, $allowed, true)) {
                throw ValidationException::withMessages(['status' => 'Transición no permitida. Revisa el estado actual.']);
            }
            if ($status === 'pending_acceptance') {
                $this->candidates($organizationId)->whereKey($grant->user_id)->firstOrFail();
                $grant->accepted_at = null;
                $grant->accepted_revision = null;
            }
            return $this->record($grant, $actor, $status, 'manager_'.$status);
        });
    }

    public function accept(User $actor, int $organizationId, int $grantId, int $revision, string $password): void
    {
        $this->transaction($organizationId, $actor, false, function (User $actor) use ($organizationId, $grantId, $revision, $password) {
            $grant = EmployeeAccessGrant::where('organization_id', $organizationId)->where('user_id', $actor->id)
                ->whereKey($grantId)->lockForUpdate()->firstOrFail();
            $this->revision($grant, $revision);
            abort_unless($grant->status === 'pending_acceptance', 409);
            $this->password($actor, $password);
            $grant->accepted_at = now();
            $grant->accepted_revision = $grant->revision + 1;
            $this->record($grant, $actor, 'active', 'holder_accepted');
        });
    }

    public function changePassword(User $actor, int $organizationId, string $current, string $password): User
    {
        return $this->transaction($organizationId, $actor, false, function (User $actor) use ($organizationId, $current, $password) {
            $grant = EmployeeAccessGrant::where('organization_id', $organizationId)->where('user_id', $actor->id)->lockForUpdate()->firstOrFail();
            abort_unless(app(EmployeeAccessPolicy::class)->view($actor, $grant), 403);
            $this->password($actor, $current);
            return app(\App\Identity\AccountCredentials::class)->rotate($actor,$password);
        });
    }

    private function password(User $actor, string $password): void
    {
        if (! Hash::check($password, $actor->password)) {
            throw ValidationException::withMessages(['current_password' => 'La contraseña actual no es correcta.']);
        }
    }

    private function revision(EmployeeAccessGrant $grant, int $revision): void
    {
        abort_unless($grant->revision === $revision, 409, 'El acceso cambió. Actualiza la página antes de continuar.');
    }

    private function record(EmployeeAccessGrant $grant, User $actor, string $status, string $reason): EmployeeAccessGrant
    {
        $from = $grant->status;
        $grant->forceFill(['status' => $status, 'revision' => $grant->revision + 1,
            'updated_by' => $actor->id, 'state_changed_at' => now()])->save();
        DB::table('employee_access_events')->insert(['organization_id' => $grant->organization_id,
            'grant_id' => $grant->id, 'actor_user_id' => $actor->id, 'revision' => $grant->revision,
            'from_status' => $from, 'to_status' => $status, 'reason_code' => $reason, 'created_at' => now()]);
        return $grant;
    }
}
