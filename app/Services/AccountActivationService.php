<?php

namespace App\Services;

use App\Models\AccountActivation;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class AccountActivationService
{
    public function __construct(private AgendaTransaction $transaction) {}

    public function inviteExecutive(array $data, int $issuer): array
    {
        Gate::forUser(User::findOrFail($issuer))->authorize('internal');
        return DB::transaction(function () use ($data, $issuer) {
            $user = new User(['name' => $data['name'], 'email' => mb_strtolower($data['email']), 'password' => Str::password(64)]);
            $user->forceFill(['internal_role' => 'commercial_executive', 'activation_pending' => true, 'is_super_admin' => false])->save();
            return [$user, $this->issueExecutive($user, $issuer)];
        });
    }

    public function issueExecutive(User $user, int $issuer): string
    {
        Gate::forUser(User::findOrFail($issuer))->authorize('internal');
        return DB::transaction(function () use ($user, $issuer) {
            $user = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            abort_unless($this->eligible(null, $user), 422);
            $this->revoke($user);
            $token = Str::random(64);
            AccountActivation::create(['organization_id' => null, 'user_id' => $user->id, 'created_by' => $issuer,
                'token_hash' => hash('sha256', $token), 'expires_at' => now()->addHours(config('acerca.activation_hours'))]);
            $url = rtrim(config('app.url'), '/').'/activate-account/'.$token;
            app(NotificationDispatcher::class)->activation($user->email, $url, 'ACERCA');
            return $url;
        });
    }

    public function createMember(Organization $organization, array $data, string $role, int $issuer): array
    {
        return $this->transaction->run($organization->id, function (Organization $organization) use ($data, $role, $issuer) {
            $user = new User(['name' => $data['name'], 'email' => mb_strtolower($data['email']), 'password' => Str::password(64)]);
            $user->forceFill(['activation_pending' => true])->save();
            $active = (bool) ($data['is_active'] ?? true);
            $organization->users()->attach($user, ['role' => $role, 'is_active' => $active]);

            return [$user, $active && $organization->is_active ? $this->issue($organization, $user, $issuer) : null];
        });
    }

    public function issue(Organization $organization, User $user, int $issuer): string
    {
        return $this->transaction->run($organization->id, function (Organization $lockedOrganization) use ($user, $issuer) {
            $lockedUser = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            if (! $this->eligible($lockedOrganization, $lockedUser)) {
                throw ValidationException::withMessages(['activation' => 'Sólo se puede generar un enlace para un usuario pendiente con acceso y negocio activos.']);
            }
            // User lock serializes issue/consume even across memberships. Raw tokens are never persisted.
            $this->revoke($lockedUser);
            $token = Str::random(64);
            AccountActivation::create([
                'organization_id' => $lockedOrganization->id, 'user_id' => $lockedUser->id, 'created_by' => $issuer,
                'token_hash' => hash('sha256', $token), 'expires_at' => now()->addHours(config('acerca.activation_hours')),
            ]);

            $url = rtrim(config('app.url'), '/').'/activate-account/'.$token;
            app(NotificationDispatcher::class)->activation($lockedUser->email, $url, $lockedOrganization->name);

            return $url;
        });
    }

    public function inspect(string $token): ?AccountActivation
    {
        if (! preg_match('/\A[a-zA-Z0-9]{64}\z/', $token)) {
            return null;
        }
        $activation = AccountActivation::with(['user', 'organization'])->where('token_hash', hash('sha256', $token))->first();

        return $activation && $this->usable($activation) ? $activation : null;
    }

    public function unavailableReason(string $token): string
    {
        if (! preg_match('/\A[a-zA-Z0-9]{64}\z/', $token)) {
            return 'unavailable';
        }
        $activation = AccountActivation::where('token_hash', hash('sha256', $token))->first();
        if ($activation?->used_at) {
            return 'used';
        }
        if ($activation && ! $activation->revoked_at && $activation->expires_at->isPast()) {
            return 'expired';
        }
        return 'unavailable';
    }

    public function consume(string $token, string $email, string $password): bool
    {
        $candidate = $this->inspect($token);
        if (! $candidate) {
            return false;
        }

        $consume = function (?Organization $organization) use ($candidate, $email, $password) {
            $user = User::whereKey($candidate->user_id)->lockForUpdate()->firstOrFail();
            $activation = AccountActivation::whereKey($candidate->id)->lockForUpdate()->firstOrFail();
            $activation->setRelation('user', $user)->setRelation('organization', $organization);
            if (! $this->usable($activation)) {
                return false;
            }
            if (mb_strtolower($user->email) !== mb_strtolower($email)) {
                throw ValidationException::withMessages(['email' => 'El correo no corresponde a esta invitación.']);
            }
            $user->forceFill(['password' => $password, 'activation_pending' => false, 'remember_token' => Str::random(60)])->save();
            $activation->update(['used_at' => now()]);
            $this->revoke($user);

            return true;
        };
        return $candidate->organization_id === null
            ? DB::transaction(fn () => $consume(null))
            : $this->transaction->run($candidate->organization_id, $consume);
    }

    public function revoke(User $user): void
    {
        // Account activation is global to the user; invalidate every outstanding invitation for that user.
        AccountActivation::withoutGlobalScope('tenant')->where('user_id', $user->id)
            ->whereNull('used_at')->whereNull('revoked_at')->update(['revoked_at' => now()]);
    }

    private function usable(AccountActivation $activation): bool
    {
        return ! $activation->used_at && ! $activation->revoked_at && $activation->expires_at->isFuture()
            && $this->eligible($activation->organization, $activation->user);
    }

    private function eligible(?Organization $organization, User $user): bool
    {
        if ($organization === null) {
            return $user->isCommercialExecutive() && $user->is_active && $user->activation_pending;
        }
        if ($user->internal_role !== null) {
            return false;
        }
        return $organization->is_active && $user->is_active && $user->activation_pending && ! $user->is_super_admin
            && $organization->users()->whereKey($user->id)->wherePivot('is_active', true)
                ->wherePivotIn('role', ['organization_admin', 'organization_editor', 'organization_viewer'])->exists();
    }
}
