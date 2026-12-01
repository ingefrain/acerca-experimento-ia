<?php

namespace App\Services;

use App\Exceptions\RecentLoyaltyVisit;
use App\Models\LoyaltyCard;
use App\Models\LoyaltyCustomer;
use App\Models\LoyaltyProgram;
use App\Models\LoyaltyReward;
use App\Models\LoyaltyVisit;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class LoyaltyOperations
{
    public function visit(int $organizationId, int $customerId, int $userId, string $key, ?int $confirmedVisitId = null): LoyaltyVisit
    {
        return DB::transaction(function () use ($organizationId, $customerId, $userId, $key, $confirmedVisitId) {
            // Same lock order as configuration; includes first card and cycle creation.
            Organization::whereKey($organizationId)->lockForUpdate()->firstOrFail();
            $customer = LoyaltyCustomer::where('organization_id', $organizationId)->findOrFail($customerId);
            if (! $customer->is_active) {
                throw ValidationException::withMessages(['customer' => 'Reactiva al consumidor antes de registrar visitas.']);
            }
            $existing = LoyaltyVisit::where('organization_id', $organizationId)->where('idempotency_key', $key)->first();
            if ($existing) {
                if ((int) $existing->card->loyalty_customer_id !== $customerId) {
                    throw ValidationException::withMessages(['idempotency_key' => 'Esta operación ya fue utilizada. Actualiza la tarjeta.']);
                }

                return $existing->load('reward');
            }
            $recent = LoyaltyVisit::where('organization_id', $organizationId)->whereNull('voided_at')
                ->whereHas('card', fn ($query) => $query->where('organization_id', $organizationId)->where('loyalty_customer_id', $customerId))
                ->where('visited_at', '>=', now()->subMinutes(5))->orderByDesc('id')->first();
            if ($recent && $recent->id !== $confirmedVisitId) {
                throw new RecentLoyaltyVisit($recent->id);
            }
            $program = LoyaltyProgram::where('organization_id', $organizationId)->first();
            if (! $program) {
                throw ValidationException::withMessages(['program' => 'Completa la configuración del programa antes de registrar visitas.']);
            }
            $card = LoyaltyCard::where('organization_id', $organizationId)->where('loyalty_customer_id', $customerId)->orderByDesc('cycle')->first();
            if (! $card || $card->visits_count === $card->visits_required) {
                $card = LoyaltyCard::create(['organization_id' => $organizationId, 'loyalty_program_id' => $program->id,
                    'loyalty_customer_id' => $customerId, 'cycle' => ($card?->cycle ?? 0) + 1, 'visits_required' => $program->visits_required]);
            }
            $now = now();
            $position = $card->visits_count + 1;
            $visit = LoyaltyVisit::create(['organization_id' => $organizationId, 'loyalty_card_id' => $card->id,
                'position' => $position, 'idempotency_key' => $key, 'visited_at' => $now, 'recorded_by' => $userId]);
            $card->update(['visits_count' => $position, 'completed_at' => $position === $card->visits_required ? $now : null]);
            $milestone = collect($card->scheme_snapshot['milestones'] ?? [])->map(fn ($row) => (object) $row)->firstWhere('position', $position);
            if ($milestone) {
                LoyaltyReward::create(['organization_id' => $organizationId, 'loyalty_program_id' => $program->id,
                    'loyalty_card_id' => $card->id, 'loyalty_milestone_id' => $milestone->id, 'loyalty_visit_id' => $visit->id,
                    'position' => $position, 'description_snapshot' => $milestone->description, 'earned_at' => $now,
                    'redeemed_at' => $now, 'redeemed_by' => $userId,
                    'redemption_idempotency_key' => $key]);
            }

            return $visit->load('reward');
        }, 3);
    }

    public function redeem(int $organizationId, int $customerId, int $rewardId, int $userId, string $key): LoyaltyReward
    {
        return DB::transaction(function () use ($organizationId, $customerId, $rewardId, $userId, $key) {
            Organization::whereKey($organizationId)->lockForUpdate()->firstOrFail();
            $customer = LoyaltyCustomer::where('organization_id', $organizationId)->findOrFail($customerId);
            if (! $customer->is_active) {
                throw ValidationException::withMessages(['customer' => 'Reactiva al consumidor antes de canjear recompensas.']);
            }
            $reward = LoyaltyReward::where('organization_id', $organizationId)
                ->whereHas('card', fn ($query) => $query->where('organization_id', $organizationId)->where('loyalty_customer_id', $customerId))
                ->lockForUpdate()->findOrFail($rewardId);
            if ($reward->invalidated_at) {
                throw ValidationException::withMessages(['reward' => 'Esta recompensa fue invalidada al anular la visita.']);
            }
            if ($reward->redeemed_at) {
                if ($reward->redemption_idempotency_key === $key) {
                    return $reward;
                }
                throw ValidationException::withMessages(['reward' => 'Esta recompensa ya fue canjeada.']);
            }
            if (LoyaltyReward::where('organization_id', $organizationId)->where('redemption_idempotency_key', $key)->exists()) {
                throw ValidationException::withMessages(['idempotency_key' => 'Esta operación ya fue utilizada. Actualiza la tarjeta.']);
            }
            $reward->update(['redeemed_at' => now(), 'redeemed_by' => $userId, 'redemption_idempotency_key' => $key]);

            return $reward;
        }, 3);
    }

    public function void(int $organizationId, int $customerId, int $visitId, int $userId, string $reason): LoyaltyVisit
    {
        return DB::transaction(function () use ($organizationId, $customerId, $visitId, $userId, $reason) {
            Organization::whereKey($organizationId)->lockForUpdate()->firstOrFail();
            $visit = LoyaltyVisit::where('organization_id', $organizationId)
                ->whereHas('card', fn ($query) => $query->where('organization_id', $organizationId)->where('loyalty_customer_id', $customerId))
                ->lockForUpdate()->findOrFail($visitId);
            // State under the same lock makes double submission an unchanged replay.
            if ($visit->voided_at) {
                return $visit;
            }
            $card = LoyaltyCard::where('organization_id', $organizationId)->where('loyalty_customer_id', $customerId)
                ->orderByDesc('cycle')->lockForUpdate()->firstOrFail();
            if ($visit->loyalty_card_id !== $card->id || $visit->position !== $card->visits_count) {
                throw ValidationException::withMessages(['visit' => 'Solo puedes anular la última visita válida del ciclo actual.']);
            }
            $reward = LoyaltyReward::where('organization_id', $organizationId)->where('loyalty_visit_id', $visit->id)->lockForUpdate()->first();
            if ($reward?->redeemed_at) {
                throw ValidationException::withMessages(['visit' => 'No puedes anular esta visita porque su recompensa ya fue canjeada.']);
            }
            if (trim($reason) === '' || mb_strlen($reason) > 500) {
                throw ValidationException::withMessages(['void_reason' => 'Indica un motivo de anulación de hasta 500 caracteres.']);
            }
            $now = now();
            $visit->update(['voided_at' => $now, 'voided_by' => $userId, 'void_reason' => trim($reason)]);
            $reward?->update(['invalidated_at' => $now]);
            $card->update(['visits_count' => $card->visits_count - 1, 'completed_at' => null]);

            return $visit;
        }, 3);
    }
}
