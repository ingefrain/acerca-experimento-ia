<?php

namespace App\Services;

use App\Models\{Organization, User, Plan, CommercialSolution, BillingOperation};
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PermanentDemo
{
    public function available(): bool
    {
        return app(SitePolicy::class)->demo()
            && in_array(strtolower((string) parse_url(config('app.url'), PHP_URL_HOST)), ['efra.biz', 'www.efra.biz'], true);
    }

    public static function assertBillable(int $organizationId): void
    {
        if (Organization::withoutGlobalScopes()->whereKey($organizationId)->where('is_permanent_demo', true)->exists()) {
            throw ValidationException::withMessages(['demo' => 'Esta cuenta demo es permanente y no admite cargos ni cambios de contratación.']);
        }
    }

    public function convert(Organization $organization, User $actor): void
    {
        abort_unless($this->available() && $actor->is_super_admin && $actor->is_active && ! $actor->activation_pending, 403);
        app(AgendaTransaction::class)->run($organization->id, function ($organization) use ($actor) {
            if ($organization->is_permanent_demo) return;
            // Do not leave a remote subscription or checkout capable of charging after conversion.
            if ($organization->subscriptions()->where(fn ($q) => $q->where('billing_mode', 'automatic')->orWhereNotNull('provider_subscription_id'))->exists()
                || BillingOperation::where('organization_id', $organization->id)->exists()
                || $organization->charges()->whereNotNull('provider')->exists()) {
                throw ValidationException::withMessages(['demo' => 'La cuenta tiene historial con un proveedor de pagos. Requiere revisión antes de convertirla; no se alteró ningún dato.']);
            }
            $solutions = CommercialSolution::whereIn('slug', array_keys(CommercialCapabilities::CATALOG))->get();
            if ($solutions->count() !== count(CommercialCapabilities::CATALOG)) {
                throw ValidationException::withMessages(['demo' => 'Completa el catálogo de servicios antes de convertir la cuenta.']);
            }
            $plan = Plan::firstOrCreate(['slug' => 'efra-permanent-demo'], [
                'name' => 'Demo permanente sin cargos', 'price' => 0, 'currency' => 'MXN',
                'billing_interval' => 'monthly', 'is_active' => false,
            ]);
            if (Money::cents($plan->price) !== 0 || $plan->is_active || $plan->currency !== 'MXN') {
                throw ValidationException::withMessages(['demo' => 'El plan interno demo tiene una configuración incompatible.']);
            }
            $organization->subscriptions()->where('is_current', true)->update(['is_current' => false]);
            $subscription = $organization->subscriptions()->create([
                'plan_id' => $plan->id, 'is_current' => true, 'is_free_trial' => false,
                'status' => 'active', 'starts_at' => now(), 'amount' => 0, 'currency' => 'MXN',
                'billing_interval' => 'monthly', 'billing_mode' => 'manual',
                'notes' => 'Demo permanente efra.biz. Sin vencimiento ni cargos.',
            ]);
            $rows = $solutions->map(function ($solution) {
                $limits = array_fill_keys(array_keys(CommercialSolutionMetrics::forSolution($solution->slug)), null);
                if (array_key_exists('active_product_sheets', $limits)) $limits['active_product_sheets'] = 2000;
                return ['commercial_solution_id' => $solution->id, 'solution_name_snapshot' => $solution->name,
                    'limits_schema_version' => CommercialSolutionMetrics::VERSION,
                    'limits' => CommercialSolutionMetrics::validate($solution->slug, $limits)];
            })->all();
            app(CommercialTerms::class)->apply($subscription, ['solutions' => $rows, 'confirmed' => true,
                'usage_timezone' => config('acerca.timezone')], $actor->id);
            $organization->forceFill(['is_permanent_demo' => true])->save();
            DB::table('organization_notes')->insert(['organization_id' => $organization->id, 'user_id' => $actor->id,
                'note' => 'Conversión a demo permanente sin cargos en efra.biz. Suscripción '.$subscription->id.'. Se conservan datos e historial financiero.',
                'created_at' => now(), 'updated_at' => now()]);
        });
    }
}
