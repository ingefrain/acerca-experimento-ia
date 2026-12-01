<?php

namespace App\Services;

use App\Models\LoyaltyCard;
use App\Models\LoyaltyCustomer;
use App\Models\LoyaltyProgram;
use App\Models\LoyaltyReward;

class LoyaltyCardPresentation
{
    public function page(LoyaltyCustomer $customer, LoyaltyProgram $program): array
    {
        $organization = $customer->organization;
        $card = LoyaltyCard::where('organization_id', $organization->id)->where('loyalty_customer_id', $customer->id)->orderByDesc('cycle')->first();
        $scheme = $card?->scheme_snapshot ?? ['name' => $program->name, 'primary_color' => $program->primary_color,
            'milestones' => $program->milestones->map(fn ($row) => ['position' => $row->position, 'description' => $row->description])->all()];
        $milestones = collect($scheme['milestones'])->map(fn ($row) => ['position' => (int) $row['position'], 'description' => $row['description']])->sortBy('position')->values();
        $count = $card?->visits_count ?? 0;
        $total = $card?->visits_required ?? $program->visits_required;
        $rewards = LoyaltyReward::where('organization_id', $organization->id)
            ->whereHas('card', fn ($query) => $query->where('organization_id', $organization->id)->where('loyalty_customer_id', $customer->id))
            ->whereNull('invalidated_at')->with('card')->orderByDesc('earned_at')->paginate(20);
        $celebrations = LoyaltyReward::where('organization_id', $organization->id)
            ->whereHas('card', fn ($query) => $query->where('organization_id', $organization->id)->where('loyalty_customer_id', $customer->id))
            ->whereNull('invalidated_at')
            ->where(fn ($query) => $query->whereNull('redeemed_at')
                ->orWhere(fn ($recent) => $recent->where('earned_at', '>=', now()->subMinutes(10))
                    ->whereHas('visit', fn ($visit) => $visit->whereColumn('loyalty_visits.idempotency_key', 'loyalty_rewards.redemption_idempotency_key'))))
            ->whereHas('card', fn ($query) => $query->whereColumn('loyalty_cards.visits_count', '>=', 'loyalty_rewards.position'))->whereNotNull('earned_at')
            ->whereHas('visit', fn ($query) => $query->whereNull('voided_at')->where('organization_id', $organization->id))
            ->orderBy('earned_at')->orderBy('id')->get()->map(fn ($reward) => [
                'description' => $reward->description_snapshot,
                'redeemed' => $reward->redeemed_at !== null,
            ])->values()->all();

        // Branding follows current configuration; earned benefits keep their frozen scheme.
        $color = preg_match('/\A#[0-9a-f]{6}\z/i', $program->primary_color ?? '') ? $program->primary_color : '#7A3CFF';
        $channels = array_map(function ($offset) use ($color) {
            $c = hexdec(substr($color, $offset, 2)) / 255;
            return $c <= .04045 ? $c / 12.92 : (($c + .055) / 1.055) ** 2.4;
        }, [1, 3, 5]);
        $light = .2126 * $channels[0] + .7152 * $channels[1] + .0722 * $channels[2] > .179;

        // Only presentation fields enter the public view. No phone, token, internal user or administrative ID.
        return ['logo_url' => $program->logoUrl(), 'business' => $organization->name, 'consumer' => $customer->name, 'program' => $scheme['name'],
            'surface' => '#faf9fd',
            'color' => $color, 'ink' => $light ? '#172033' : '#ffffff', 'readable_color' => $light ? '#172033' : $color,
            'cycle' => $card?->cycle ?? 1, 'count' => $count, 'total' => $total, 'milestones' => $milestones,
            'next' => $milestones->first(fn ($row) => $row['position'] > $count),
            'rewards' => $rewards->map(fn ($reward) => ['description' => $reward->description_snapshot, 'cycle' => $reward->card->cycle,
                'position' => $reward->position, 'redeemed' => $reward->redeemed_at !== null]),
            'pagination' => $rewards->links(),
            'celebration' => ['events' => $celebrations]];
    }
}
