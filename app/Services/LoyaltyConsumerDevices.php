<?php

namespace App\Services;

use App\Models\LoyaltyBinding;
use App\Models\LoyaltyConsumerDevice;
use App\Models\LoyaltyCustomer;
use App\Models\LoyaltySelfServicePortal;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LoyaltyConsumerDevices
{
    public function hash(string $token): string
    {
        abort_unless(preg_match('/\A[0-9a-f]{64}\z/', $token), 403);

        return hash('sha256', $token);
    }

    private function live(LoyaltyConsumerDevice $d): bool
    {
        return ! $d->revoked_at && $d->expires_at->isFuture();
    }

    public function recognize(string $code, string $token, bool $commercial = true): ?LoyaltyConsumerDevice
    {
        if (! preg_match('/\A[0-9a-f]{64}\z/', $token)) {
            return null;
        }
        $p = LoyaltySelfServicePortal::where('code', $code)->first();
        if (! $p) {
            return null;
        }
        $d = LoyaltyConsumerDevice::where('organization_id', $p->organization_id)->where('token_hash', $this->hash($token))->first();
        if (! $d || ! $this->live($d)) {
            return null;
        }
        if ($commercial && (! app(LoyaltySelfServiceAccess::class)->available($code) || ! $d->customer?->is_active)) {
            return null;
        }

        return $d;
    }

    private function candidate(array $c, int $org, string $kind, int $id): string
    {
        abort_unless(($c['org'] ?? null) === $org && ($c['kind'] ?? null) === $kind && ($c['id'] ?? null) === $id
            && is_int($c['until'] ?? null) && $c['until'] > now()->timestamp && $c['until'] <= now()->addMinutes(10)->timestamp
            && is_string($c['key'] ?? null) && Str::isUuid($c['key']), 403);

        return $this->hash($c['token'] ?? '');
    }

    public function issue(string $code, string $browserSecret, array $candidate): LoyaltyConsumerDevice
    {
        return DB::transaction(function () use ($code, $browserSecret, $candidate) {
            $p = app(LoyaltyBindings::class)->portal($code);
            Organization::whereKey($p->organization_id)->lockForUpdate()->firstOrFail();
            $b = app(LoyaltyBindings::class)->current($code, $browserSecret);
            abort_unless($b, 403);
            $b = LoyaltyBinding::whereKey($b->id)->lockForUpdate()->firstOrFail();
            $hash = $this->candidate($candidate, $p->organization_id, 'issue', $b->id);
            $existing = LoyaltyConsumerDevice::where('loyalty_binding_id', $b->id)->lockForUpdate()->first();
            if ($existing) {
                abort_unless($this->live($existing) && hash_equals($existing->token_hash, $hash) && $existing->customer?->is_active, 403);

                return $existing;
            }
            // Consumed 2.2 grants are never silently promoted.
            abort_unless($b->status === 'authorized', 403);
            app(LoyaltyBindings::class)->redeem($code, $browserSecret);
            LoyaltyConsumerDevice::where('organization_id', $p->organization_id)->where('loyalty_customer_id', $b->loyalty_customer_id)
                ->whereNull('revoked_at')->update(['revoked_at' => now(), 'revocation_reason' => 'recovery', 'updated_at' => now()]);
            $d = new LoyaltyConsumerDevice;
            $d->forceFill(['organization_id' => $p->organization_id, 'loyalty_customer_id' => $b->loyalty_customer_id, 'loyalty_binding_id' => $b->id,
                'token_hash' => $hash, 'enrolled_at' => now(), 'issued_at' => now(), 'expires_at' => now()->addDays(180), 'generation' => 1])->save();
            // A persistent grant must not leave a second, temporary authorization usable.
            $b->forceFill(['revoked_at' => now()])->save();

            return $d;
        }, 3);
    }

    public function renew(string $code, string $oldToken, array $candidate): LoyaltyConsumerDevice
    {
        return DB::transaction(function () use ($code, $oldToken, $candidate) {
            $p = app(LoyaltyBindings::class)->portal($code);
            Organization::whereKey($p->organization_id)->lockForUpdate()->firstOrFail();
            $p = app(LoyaltyBindings::class)->portal($code); // Recheck after waiting for the organization lock.
            $d = LoyaltyConsumerDevice::where('organization_id', $p->organization_id)->lockForUpdate()->findOrFail($candidate['id'] ?? 0);
            $hash = $this->candidate($candidate, $p->organization_id, 'renew', $d->id);
            abort_unless($this->live($d) && $d->customer?->is_active, 403);
            $notice = app(LoyaltyBindings::class)->notice($p->organization);
            if (! app(LoyaltyBindings::class)->sameEvidence($d->binding->privacy_evidence, $notice)) {
                throw ValidationException::withMessages(['privacy' => 'Revisa el aviso vigente antes de renovar.']);
            }
            // A retry proves possession of the NEW credential, never just the invalid old token.
            if ($d->generation === ($candidate['generation'] ?? -2) + 1 && $d->last_rotation_key === $candidate['key'] && hash_equals($d->token_hash, $hash)) {
                return $d;
            }
            abort_unless($d->generation === ($candidate['generation'] ?? null) && hash_equals($d->token_hash, $this->hash($oldToken)), 403);
            if ($d->expires_at->greaterThan(now()->addDays(30))) {
                throw ValidationException::withMessages(['renew' => 'Podrás renovar durante los últimos 30 días de vigencia.']);
            }
            $d->forceFill(['token_hash' => $hash, 'generation' => $d->generation + 1, 'issued_at' => now(), 'expires_at' => now()->addDays(180), 'last_rotation_key' => $candidate['key']])->save();

            return $d;
        }, 3);
    }

    public function forget(string $code, string $token): void
    {
        DB::transaction(function () use ($code, $token) {
            $p = LoyaltySelfServicePortal::where('code', $code)->firstOrFail();
            Organization::whereKey($p->organization_id)->lockForUpdate()->firstOrFail();
            $d = LoyaltyConsumerDevice::where('organization_id', $p->organization_id)->where('token_hash', $this->hash($token))->lockForUpdate()->first();
            if ($d && ! $d->revoked_at) {
                $d->forceFill(['revoked_at' => now(), 'revocation_reason' => 'consumer'])->save();
            }
        }, 3);
    }

    public function revoke(int $org, int $customer, int $device, User $actor): void
    {
        DB::transaction(function () use ($org, $customer, $device, $actor) {
            $organization = Organization::whereKey($org)->lockForUpdate()->firstOrFail();
            $owner = LoyaltyCustomer::where('organization_id', $org)->findOrFail($customer);
            app(LoyaltyBindingAuthorization::class)->check($organization, $actor, $owner);
            $d = LoyaltyConsumerDevice::where('organization_id', $org)->where('loyalty_customer_id', $customer)->lockForUpdate()->findOrFail($device);
            if (! $d->revoked_at) {
                $d->forceFill(['revoked_at' => now(), 'revoked_by' => $actor->id, 'revocation_reason' => 'staff'])->save();
            }
        }, 3);
    }

    public function acknowledge(string $code, string $token, array $notice): void
    {
        DB::transaction(function () use ($code, $token, $notice) {
            $p = app(LoyaltyBindings::class)->portal($code);
            Organization::whereKey($p->organization_id)->lockForUpdate()->firstOrFail();
            $d = $this->recognize($code, $token);
            abort_unless($d, 403);
            $actual = app(LoyaltyBindings::class)->notice($p->organization);
            if (! app(LoyaltyBindings::class)->sameEvidence($actual, $notice)) {
                throw ValidationException::withMessages(['privacy' => 'El aviso cambió. Actualiza la página.']);
            }
            $b = $d->binding;
            if (! app(LoyaltyBindings::class)->sameEvidence($b->privacy_evidence, $notice)) {
                $history = $b->privacy_history;
                $history[] = ['notice' => $notice, 'method' => 'device_notice_reviewed', 'occurred_at' => now()->toIso8601String()];
                $b->forceFill(['privacy_evidence' => $notice, 'privacy_history' => $history])->save();
            }
        }, 3);
    }
}
