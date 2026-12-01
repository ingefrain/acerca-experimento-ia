<?php

namespace App\Services;

use App\Models\Charge;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\SubscriptionStateChange;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Explicit first-order issuance; reading a quote never issues an order. */
class TrialFirstOrder
{
    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['trial_order' => $message]);
    }

    private function terms(Plan $plan): array
    {
        if (! $plan->is_active || $plan->currency !== 'MXN' || $plan->billing_interval !== 'monthly'
            || Money::cents($plan->price) <= 0 || $plan->slug === FreeTrial::PLAN) {
            $this->fail('Esta oferta ya no está disponible. Selecciona otra preferencia.');
        }
        if ($plan->solutions()->whereHas('commercialSolution', fn ($q) => $q->where('is_active', false))->exists()) {
            $this->fail('Una solución de esta oferta ya no está disponible. Revisa tu preferencia.');
        }
        $snapshot = app(CommercialTerms::class)->freeze($plan);
        if (! $snapshot['confirmed']) {
            $this->fail('La oferta no tiene servicios configurados.');
        }

        return ['plan_id' => $plan->id, 'name' => $plan->name, 'description' => $plan->description,
            'amount' => $plan->price, 'currency' => $plan->currency, 'interval' => $plan->billing_interval,
            'snapshot' => $snapshot];
    }

    private function digest(array $terms): string
    {
        return hash('sha256', json_encode($terms, JSON_THROW_ON_ERROR));
    }

    private function matchesSnapshot(Subscription $selection, array $terms): bool
    {
        if (Money::cents($selection->amount) !== Money::cents($terms['amount'])
            || $selection->currency !== $terms['currency'] || $selection->billing_interval !== $terms['interval']
            || $selection->usage_timezone !== $terms['snapshot']['usage_timezone']) {
            return false;
        }
        $rows = $selection->solutions()->orderBy('commercial_solution_id')->get();
        if ($rows->count() !== count($terms['snapshot']['solutions'])) {
            return false;
        }
        foreach ($terms['snapshot']['solutions'] as $i => $expected) {
            foreach ($expected as $key => $value) {
                $actual = $key === 'limits' ? (array) $rows[$i]->limits : $rows[$i]->getAttribute($key);
                if ($actual != $value) {
                    return false;
                }
            }
        }

        return true;
    }

    private function orderHistory(Subscription $selection): string
    {
        return hash('sha256', $selection->charges()->orderBy('id')->get(['id', 'status', 'updated_at'])->toJson());
    }

    public function quote(Subscription $selection): array
    {
        return DB::transaction(function () use ($selection) {
            $plan = Plan::lockForUpdate()->findOrFail($selection->plan_id);
            $terms = $this->terms($plan);
            $token = Crypt::encryptString(json_encode(['organization' => $selection->organization_id,
                'selection' => $selection->id, 'digest' => $this->digest($terms), 'history' => $this->orderHistory($selection),
                'expires' => now()->addMinutes(20)->timestamp], JSON_THROW_ON_ERROR));

            return ['token' => $token, 'terms' => $terms];
        });
    }

    public function prepare(Organization $organization, int $selectionId, string $token): Charge
    {
        try {
            $quote = json_decode(Crypt::decryptString($token), true, 32, JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            $this->fail('La revisión no es válida. Recarga las condiciones.');
        }
        if (($quote['organization'] ?? null) !== $organization->id || ($quote['selection'] ?? null) !== $selectionId) {
            $this->fail('La revisión no corresponde a esta organización y preferencia.');
        }

        return app(AgendaTransaction::class)->run($organization->id, function ($organization) use ($selectionId, $token, $quote) {
            PermanentDemo::assertBillable($organization->id);
            $trial = $organization->subscriptions()->where('is_free_trial', true)->lockForUpdate()->firstOrFail();
            if (! $organization->is_active || $trial->trial_ends_at->isFuture()) {
                $this->fail('Sólo puedes generar la orden cuando termine tu prueba.');
            }
            // A replay of the exact accepted review cannot issue another order, even after repricing.
            $key = hash('sha256', $token);
            $replay = $organization->charges()->where('trial_order_key', $key)->first();
            if ($replay) {
                return $replay;
            }
            if (! $trial->is_current) {
                $this->fail('La prueba ya no es la contratación efectiva. Revisa tu suscripción.');
            }
            if (($quote['expires'] ?? 0) <= now()->timestamp) {
                $this->fail('La revisión venció. Recarga las condiciones.');
            }
            $selected = $organization->subscriptions()->where('trial_subscription_id', $trial->id)
                ->where('status', '!=', 'cancelled')->lockForUpdate()->first();
            if (! $selected) {
                $this->fail('No hay una preferencia vigente. Selecciona un plan.');
            }
            if ($selected->id !== $selectionId) {
                $this->fail('Tu preferencia cambió. Revisa la selección actual.');
            }
            if ($selected->paid_through || $selected->is_current || $selected->payments()->exists()) {
                $this->fail('Esta contratación ya tiene pagos o cobertura. No se emitirá otra primera orden.');
            }
            $charges = $selected->charges()->lockForUpdate()->get();
            $usable = $charges->where('status', 'pending');
            if ($usable->count() === 1 && $charges->every(fn ($c) => in_array($c->status, ['pending', 'cancelled'], true))) {
                // An existing order retains its original terms. Checkout handles reconciliation.
                return $usable->first();
            }
            if (! app(FreeTrial::class)->replaceable($selected)) {
                $this->fail('Hay pagos, una orden o una operación de proveedor pendiente de conciliación. No se emitirá otra orden.');
            }
            if (! hash_equals($quote['history'] ?? '', $this->orderHistory($selected))) {
                $this->fail('El estado de las órdenes cambió. Revisa nuevamente antes de generar otra orden.');
            }
            $plan = Plan::lockForUpdate()->findOrFail($selected->plan_id);
            $terms = $this->terms($plan);
            if (! hash_equals($quote['digest'], $this->digest($terms))) {
                $this->fail('El precio o las condiciones cambiaron. Revísalos y confirma nuevamente.');
            }
            app(TrialOfferCapacity::class)->assertFits($organization, $terms['snapshot']);
            // Preserve the old snapshot, even when current catalog terms have changed.
            $old = $selected;
            if (! $this->matchesSnapshot($selected, $terms)) {
                $before = SubscriptionStateChange::snapshot($old);
                $old->update(['status' => 'cancelled', 'is_current' => false, 'cancelled_at' => now(), 'ends_at' => now()]);
                SubscriptionStateChange::create(['organization_id' => $organization->id, 'subscription_id' => $old->id,
                    'user_id' => auth()->id(), 'from_status' => $before['status'], 'to_status' => 'cancelled',
                    'metadata' => SubscriptionStateChange::evidence('trial_terms_replaced', 'Confirmación de nuevas condiciones antes del primer pago',
                        ['type' => 'trial_subscription', 'id' => $trial->id], $before, SubscriptionStateChange::snapshot($old), $old->starts_at, $old->paid_through)]);
                $selected = $organization->subscriptions()->create(['trial_subscription_id' => $trial->id,
                    'plan_id' => $plan->id, 'status' => 'suspended', 'is_current' => false, 'starts_at' => now(),
                    'amount' => $plan->price, 'currency' => 'MXN', 'billing_interval' => 'monthly', 'billing_mode' => 'manual']);
                app(CommercialTerms::class)->apply($selected, $terms['snapshot'], auth()->id());
            }
            $charge = $selected->charges()->make(['organization_id' => $organization->id, 'kind' => 'subscription',
                'amount' => $selected->amount, 'currency' => 'MXN', 'due_date' => now(), 'status' => 'pending',
                'created_by' => auth()->id(), 'concept' => 'Primera mensualidad: '.$plan->name]);
            $charge->forceFill(['trial_order_key' => $key])->save();
            DB::table('organization_notes')->insert(['organization_id' => $organization->id, 'user_id' => auth()->id(),
                'note' => 'Contratación explícita después de prueba. Preferencia '.$old->id.'; contrato '.$selected->id.
                    '; orden '.$charge->id.'. Condiciones anteriores y cargos cancelados conservados.',
                'created_at' => now(), 'updated_at' => now()]);

            return $charge;
        });
    }
}
