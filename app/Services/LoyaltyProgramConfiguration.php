<?php

namespace App\Services;

use App\Models\LoyaltyProgram;
use App\Models\LoyaltyMilestone;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;

class LoyaltyProgramConfiguration
{
    public function save(Organization $organization, array $data): LoyaltyProgram
    {
        return DB::transaction(function () use ($organization, $data) {
            // Also serializes first-time creation, before a program row exists.
            Organization::whereKey($organization->id)->lockForUpdate()->firstOrFail();
            $program = LoyaltyProgram::where('organization_id', $organization->id)->lockForUpdate()->first()
                ?? new LoyaltyProgram(['organization_id' => $organization->id]);
            $current = $program->exists ? $program->milestones()->orderBy('position')->get() : collect();
            $incoming = collect($data['milestones'])->sortBy('position')->values();
            $incoming = $incoming->map(fn ($row) => ['position' => (int) $row['position'], 'description' => trim($row['description'])]);
            $fields = ['name' => trim($data['name']), 'primary_color' => $data['primary_color'] ?? $program->primary_color ?? '#7C3AED', 'visits_required' => (int) $data['visits_required']];
            $changed = $program->name !== $fields['name'] || $program->primary_color !== $fields['primary_color']
                || $program->visits_required !== $fields['visits_required']
                || $current->map(fn ($row) => ['position' => $row->position, 'description' => $row->description])->all() !== $incoming->all();
            if ($program->exists && $changed && $program->cards()->exists()) {
                $program->scheme_version++;
            }
            // Historical milestone IDs remain available to the frozen card snapshots.
            if ($program->exists) {
                LoyaltyMilestone::where('organization_id', $organization->id)->where('loyalty_program_id', $program->id)->update(['is_current' => false]);
            }
            $program->fill($fields)->save();
            foreach ($incoming as $row) {
                $milestone = LoyaltyMilestone::where('organization_id', $organization->id)->where('loyalty_program_id', $program->id)->where('position', $row['position'])->first();
                if ($milestone) {
                    $milestone->update(['description' => $row['description'], 'is_current' => true]);
                } else {
                    $program->milestones()->create(['organization_id' => $organization->id, 'position' => $row['position'], 'description' => trim($row['description'])]);
                }
            }

            return $program;
        }, 3);
    }
}
