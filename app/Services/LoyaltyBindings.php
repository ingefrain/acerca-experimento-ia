<?php

namespace App\Services;

use App\Models\LoyaltyBinding;
use App\Models\LoyaltyCard;
use App\Models\LoyaltyCustomer;
use App\Models\LoyaltySelfServicePortal;
use App\Models\Organization;
use App\Models\User;
use App\Rules\MexicanPhone;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class LoyaltyBindings
{
    public function challenge(): array
    {
        $number = sprintf('%02d', random_int(0, 99));
        $options = [$number];
        while (count($options) < 3) {
            $candidate = sprintf('%02d', random_int(0, 99));
            if (! in_array($candidate, $options, true)) {
                $options[] = $candidate;
            }
        }
        for ($i = 2; $i > 0; $i--) {
            $j = random_int(0, $i);
            [$options[$i], $options[$j]] = [$options[$j], $options[$i]];
        }
        return ['confirmation_number' => $number, 'confirmation_options' => $options];
    }

    public function portal(string $code): LoyaltySelfServicePortal
    {
        $portal = app(LoyaltySelfServiceAccess::class)->available($code);
        abort_unless($portal, 404);

        return $portal;
    }

    public function notice(Organization $organization): array
    {
        $notice = app(LegalDocumentService::class)->productPrivacyNotice($organization);
        abort_unless($notice, 404);

        return $notice->noticeEvidence();
    }

    public function sameEvidence(array $current, array $shown): bool
    {
        // PostgreSQL JSONB canonicalizes key order; compare values and types, not insertion order.
        ksort($current);
        ksort($shown);

        return $current === $shown;
    }

    private function checkNotice(Organization $organization, array $evidence): void
    {
        if (! $this->sameEvidence($this->notice($organization), $evidence)) {
            throw ValidationException::withMessages(['privacy' => 'El aviso cambió. Revisa la versión vigente antes de continuar.']);
        }
    }

    public function hash(string $secret): string
    {
        abort_unless(preg_match('/\A[0-9a-f]{64}\z/', $secret), 404);

        return hash('sha256', $secret);
    }

    public function request(string $code, string $secret, string $ip, string $key, string $name, string $phone, array $notice, bool $privacyAccepted = false): LoyaltyBinding
    {
        $phone = LoyaltyCustomer::normalizePhone($phone);
        Validator::make(['name' => $name, 'phone' => $phone, 'key' => $key], [
            'name' => ['required', 'string', 'max:255', 'regex:/\S/u'], 'phone' => ['required', new MexicanPhone], 'key' => ['required', 'uuid'],
        ])->validate();
        $hash = $this->hash($secret);

        return DB::transaction(function () use ($code, $hash, $ip, $key, $name, $phone, $notice, $privacyAccepted) {
            $portal = $this->portal($code);
            $org = Organization::whereKey($portal->organization_id)->lockForUpdate()->firstOrFail();
            $this->portal($code); // Recheck coverage after waiting on the organization lock.
            $this->checkNotice($org, $notice);
            $this->maintainLocked($org->id);
            $browser = LoyaltyBinding::where('organization_id', $org->id)->where('browser_hash', $hash);
            $retry = (clone $browser)->where('idempotency_key', strtolower($key))->first();
            if ($retry) {
                return $retry;
            }
            $pending = (clone $browser)->whereIn('status', ['pending', 'authorized'])->first();
            if ($pending) {
                return $pending;
            } // Same browser only, never disclose a phone match.
            $ipHash = hash_hmac('sha256', $ip, config('app.key'));
            $recent = LoyaltyBinding::where('organization_id', $org->id)->where('created_at', '>', now()->subMinutes(10));
            if ((clone $recent)->where('browser_hash', $hash)->count() >= 3
                || (clone $recent)->where('ip_hash', $ipHash)->count() >= 10 || $recent->count() >= 100) {
                throw ValidationException::withMessages(['frequency' => 'Espera unos minutos antes de volver a solicitar.']);
            }
            $now = now()->startOfSecond();
            $binding = new LoyaltyBinding;
            $binding->forceFill(['organization_id' => $org->id, 'browser_hash' => $hash, 'ip_hash' => $ipHash,
                'idempotency_key' => strtolower($key), 'display_code' => strtoupper(bin2hex(random_bytes(4))),
                'proposed_name' => trim($name), 'proposed_phone' => $phone, 'privacy_evidence' => $notice,
                'privacy_history' => [['notice' => $notice, 'method' => $privacyAccepted ? 'accepted_with_submission' : 'notice_with_submission', 'occurred_at' => $now->toIso8601String()]],
                'status' => 'pending', 'created_at' => $now, 'updated_at' => $now, 'expires_at' => $now->copy()->addMinutes(10)] + $this->challenge())->save();

            return $binding;
        }, 3);
    }

    public function current(string $code, string $secret, bool $readOnly = false): ?LoyaltyBinding
    {
        $portal = $this->portal($code);
        if (! $readOnly) {
            $this->maintain($portal->organization_id);
        }
        $binding = LoyaltyBinding::where('organization_id', $portal->organization_id)->where('browser_hash', $this->hash($secret))->latest('id')->first();
        if ($binding && in_array($binding->status, ['pending', 'authorized'], true) && $binding->expires_at->lte(now())) {
            $binding->status = 'expired'; // Projection only; no writes on GET.
        }

        return $binding;
    }

    public function resolve(int $organizationId, int $id, User $actor, string $decision, ?string $selection = null, bool $confirmRecovery = false): LoyaltyBinding
    {
        abort_unless(in_array($decision, ['authorized', 'rejected'], true), 422);

        return DB::transaction(function () use ($organizationId, $id, $actor, $decision, $selection, $confirmRecovery) {
            $org = Organization::whereKey($organizationId)->lockForUpdate()->firstOrFail();
            $binding = LoyaltyBinding::where('organization_id', $org->id)->lockForUpdate()->findOrFail($id);
            $customer = $binding->loyalty_customer_id ? LoyaltyCustomer::where('organization_id', $org->id)->findOrFail($binding->loyalty_customer_id)
                : LoyaltyCustomer::where('organization_id', $org->id)->where('phone_normalized', $binding->proposed_phone)->first();
            app(LoyaltyBindingAuthorization::class)->check($org, $actor, $binding->operation === 'new' ? null : $customer);
            $portal = LoyaltySelfServicePortal::where('organization_id', $org->id)->firstOrFail();
            $this->portal($portal->code);
            $this->maintainLocked($org->id);
            $binding->refresh();
            if ($binding->status === 'expired') {
                return $binding;
            }
            if ($selection !== null && $decision === 'authorized' && in_array($binding->status, ['authorized', 'consumed'], true)
                && ! hash_equals((string) $binding->confirmation_number, $selection)) {
                throw ValidationException::withMessages(['selection' => 'La solicitud ya fue resuelta.']);
            }
            if ($binding->status === $decision || ($binding->status === 'consumed' && $decision === 'authorized')) {
                return $binding;
            }
            if ($binding->status !== 'pending') {
                throw ValidationException::withMessages(['binding' => 'La solicitud ya fue resuelta.']);
            }
            if ($decision === 'authorized') {
                // Numeric challenges remain compatible for existing internal callers.
                // The staff confirmation flow does not require a number.
                if ($selection !== null && (! is_string($binding->confirmation_number)
                    || ! in_array($selection, $binding->confirmation_options ?? [], true)
                    || ! hash_equals($binding->confirmation_number, $selection))) {
                    // Commit failure under the lock; throwing would roll back the attempt.
                    $binding->forceFill(['status' => 'rejected', 'resolved_by' => $actor->id,
                        'resolved_at' => now(), 'confirmation_failed_at' => now()])->save();
                    return $binding;
                }
                $this->checkNotice($org, $binding->privacy_evidence);
                if ($customer && ! $confirmRecovery) {
                    throw ValidationException::withMessages(['recovery' => 'Confirma expresamente la recuperación de la tarjeta existente.']);
                }
                if ($customer && ! $customer->is_active) {
                    throw ValidationException::withMessages(['customer' => 'Consumidor inactivo. No se reactiva desde este flujo.']);
                }
                $operation = $customer ? 'recovery' : 'new';
                $customer ??= app(LoyaltyCommercial::class)->register($org, $binding->proposed_name, $binding->proposed_phone);
                if (! $customer->cards()->exists()) {
                    $program = $org->loyaltyProgram()->firstOrFail();
                    LoyaltyCard::create(['organization_id' => $org->id, 'loyalty_customer_id' => $customer->id,
                        'loyalty_program_id' => $program->id, 'cycle' => 1, 'visits_required' => $program->visits_required]);
                }
                $binding->forceFill(['loyalty_customer_id' => $customer->id, 'operation' => $operation]);
            }
            $binding->forceFill(['status' => $decision, 'resolved_by' => $actor->id, 'resolved_at' => now()])->save();

            return $binding;
        }, 3);
    }

    public function acknowledge(string $code, string $secret, array $notice): void
    {
        DB::transaction(function () use ($code, $secret, $notice) {
            $portal = $this->portal($code);
            $org = Organization::whereKey($portal->organization_id)->lockForUpdate()->firstOrFail();
            $this->checkNotice($org, $notice);
            $binding = $this->current($code, $secret);
            abort_unless($binding && in_array($binding->status, ['pending', 'authorized', 'consumed'], true), 404);
            if (! $this->sameEvidence($binding->privacy_evidence, $notice)) {
                $history = $binding->privacy_history;
                $history[] = ['notice' => $notice, 'method' => 'notice_reviewed', 'occurred_at' => now()->toIso8601String()];
                $binding->forceFill(['privacy_evidence' => $notice, 'privacy_history' => $history])->save();
            }
        }, 3);
    }

    public function redeem(string $code, string $secret): LoyaltyBinding
    {
        return DB::transaction(function () use ($code, $secret) {
            $portal = $this->portal($code);
            $org = Organization::whereKey($portal->organization_id)->lockForUpdate()->firstOrFail();
            $this->portal($code);
            $binding = $this->current($code, $secret);
            abort_unless($binding, 404);
            $binding = LoyaltyBinding::whereKey($binding->id)->lockForUpdate()->firstOrFail();
            $this->checkNotice($org, $binding->privacy_evidence);
            if ($binding->status === 'consumed') {
                abort_unless(! $binding->revoked_at && $binding->access_expires_at->isFuture(), 403);

                return $binding; // Never extend the grant on replay.
            }
            if ($binding->status !== 'authorized') {
                throw ValidationException::withMessages(['binding' => 'La solicitud no está autorizada o ya venció.']);
            }
            $customer = LoyaltyCustomer::where('organization_id', $org->id)->findOrFail($binding->loyalty_customer_id);
            abort_unless($customer->is_active, 403);
            // 2.2 revokes only these short-lived bridge grants. No persistent devices exist yet.
            LoyaltyBinding::where('organization_id', $org->id)->where('loyalty_customer_id', $customer->id)
                ->where('status', 'consumed')->whereNull('revoked_at')->update(['revoked_at' => now()]);
            $binding->forceFill(['status' => 'consumed', 'consumed_at' => now(), 'access_expires_at' => now()->addMinutes(30)])->save();

            return $binding;
        }, 3);
    }

    public function card(string $code, string $secret): LoyaltyCard
    {
        $binding = $this->current($code, $secret);
        abort_unless($binding?->status === 'consumed' && ! $binding->revoked_at && $binding->access_expires_at->isFuture(), 403);
        $org = Organization::findOrFail($binding->organization_id);
        $this->checkNotice($org, $binding->privacy_evidence);
        abort_unless($binding->customer?->is_active, 403);

        return LoyaltyCard::where('organization_id', $org->id)->where('loyalty_customer_id', $binding->loyalty_customer_id)->latest('cycle')->firstOrFail();
    }

    public function maintainAll(): void
    {
        // Includes inactive organizations without requiring a panel visit or valid contract.
        LoyaltyBinding::query()->select('organization_id')->distinct()->orderBy('organization_id')->pluck('organization_id')
            ->each(fn ($org) => $this->maintain((int) $org));
    }

    public function maintain(int $org): void
    {
        DB::transaction(function () use ($org) {
            Organization::whereKey($org)->lockForUpdate()->firstOrFail();
            $this->maintainLocked($org);
        }, 3);
    }

    private function maintainLocked(int $org): void
    {
        LoyaltyBinding::where('organization_id', $org)->whereIn('status', ['pending', 'authorized'])
            ->where('expires_at', '<=', now())->update(['status' => 'expired', 'updated_at' => now()]);
        // Opportunistic minimization on portal/admin use; audit references remain, no scheduler needed.
        LoyaltyBinding::where('organization_id', $org)->whereNotIn('status', ['pending', 'authorized'])
            ->where('created_at', '<=', now()->subDay())->whereNull('purged_at')
            ->update(['proposed_name' => null, 'proposed_phone' => null, 'ip_hash' => null, 'purged_at' => now()]);
    }
}
