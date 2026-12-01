<?php

namespace App\Services;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class CommercialAcquisition
{
    public function sellers()
    {
        return User::where('internal_role', 'commercial_executive')->where('is_super_admin', false)
            ->where('is_active', true)->where('activation_pending', false)->orderBy('name')->get();
    }

    public function rules(User $actor): array
    {
        return ['acquisition_type' => ['prohibited'], 'acquired_by' => $actor->isCommercialExecutive()
            ? ['prohibited']
            : ['nullable', 'integer', Rule::exists('users', 'id')->where(fn ($query) => $query
                ->where('internal_role', 'commercial_executive')->where('is_super_admin', false)
                ->where('is_active', true)->where('activation_pending', false))]];
    }

    public function resolve(User $actor, array $data): array
    {
        $seller = $actor->isCommercialExecutive() ? $actor->id : ($data['acquired_by'] ?? null);
        if (! $actor->isCommercialExecutive()) Gate::forUser($actor)->authorize('internal');
        if ($seller && ! User::whereKey($seller)->where('internal_role', 'commercial_executive')->where('is_super_admin', false)
            ->where('is_active', true)->where('activation_pending', false)->exists()) {
            throw \Illuminate\Validation\ValidationException::withMessages(['acquired_by' => 'Selecciona un ejecutivo comercial activo.']);
        }
        return ['acquisition_type' => $seller ? 'vendedor' : 'directa', 'acquired_by' => $seller ?: null];
    }

    public function correct(Organization $organization, User $actor, array $data): void
    {
        Gate::forUser($actor)->authorize('internal');
        app(AgendaTransaction::class)->run($organization->id, function (Organization $locked) use ($actor, $data) {
            $new = $this->resolve($actor, $data);
            $old = $locked->only(['acquisition_type', 'acquired_by']);
            $describe = function (array $value): string {
                if ($value['acquisition_type'] === null) return 'Sin clasificar';
                if ($value['acquisition_type'] === 'directa') return 'Captación directa';
                $seller = User::findOrFail($value['acquired_by']);
                return "Vendedor: {$seller->name} (usuario {$seller->id})";
            };
            $note = "Corrección de atribución comercial\nAnterior: ".$describe($old)
                ."\nNueva: ".$describe($new)."\nResponsable: {$actor->name} (usuario {$actor->id})"
                ."\nFecha UTC: ".now()->utc()->toIso8601String()."\nMotivo: ".$data['reason'];
            $locked->forceFill($new)->save();
            $history = $locked->internalNotes()->make(['note' => $note]);
            $history->user_id = $actor->id;
            $history->save();
        });
    }
}
