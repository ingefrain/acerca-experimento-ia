<?php

namespace Database\Seeders;

use App\Models\CommercialSolution;
use App\Models\Plan;
use App\Services\CommercialCapabilities;
use App\Services\LoyaltyCommercial;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class LoyaltyCommercialCatalogSeeder extends Seeder
{
    public function run(bool $repairLocal = false, bool $confirmed = false): void
    {
        if (app()->environment('production') && ! $confirmed && ! ($this->command?->option('force') ?? false)) {
            throw new RuntimeException('La inicialización en producción requiere db:seed --force explícito.');
        }
        if ($repairLocal) {
            $config = config('database.connections.'.config('database.default'));
            if (! app()->environment('local') || ($config['driver'] ?? '') !== 'pgsql' || ($config['database'] ?? '') !== 'acerca_dev'
                || ! in_array($config['host'] ?? '', ['localhost', '127.0.0.1', '::1'], true) || ! empty($config['url'])) {
                throw new RuntimeException('La reparación autorizada sólo se permite en PostgreSQL local acerca_dev.');
            }
        }
        DB::transaction(function () use ($repairLocal) {
            $solution = CommercialSolution::firstOrCreate(['slug' => 'loyalty'], CommercialCapabilities::CATALOG['loyalty']);
            foreach (LoyaltyCommercial::TIERS as $key => $fields) {
                $level = $solution->levels()->firstOrCreate(['key' => $key], ['name' => $fields['name'], 'metric' => 'active_customers',
                    'capacity' => $fields['capacity'], 'monthly_price' => $fields['cents'] / 100, 'is_active' => true]);
                if ($level->metric !== 'active_customers' || $level->capacity !== $fields['capacity']) {
                    throw new RuntimeException("Conflicto en el nivel $key; no se sobrescribió.");
                }
                $slug = 'fidelizacion-'.match ($key) { 'essential' => 'esencial', 'business' => 'negocio', 'unlimited' => 'ilimitado' };
                $plan = Plan::firstOrCreate(['slug' => $slug], ['name' => 'Fidelización '.$fields['name'], 'price' => $fields['cents'] / 100,
                    'currency' => 'MXN', 'billing_interval' => 'monthly', 'is_active' => true]);
                Plan::whereKey($plan->id)->lockForUpdate()->firstOrFail();
                if ($plan->currency !== 'MXN' || $plan->billing_interval !== 'monthly' || $plan->price <= 0) {
                    throw new RuntimeException("Condiciones incompatibles en $slug; revisa el plan.");
                }
                $rows = $plan->solutions()->get();
                $contractCount = $plan->subscriptions()->count();
                if ($rows->isEmpty() && $plan->wasRecentlyCreated) {
                    $plan->solutions()->create(['commercial_solution_id' => $solution->id, 'limits' => ['active_customers' => $fields['capacity']]]);
                } else {
                    if ($rows->count() !== 1 || $rows->first()->commercial_solution_id !== $solution->id) {
                        throw new RuntimeException("Inclusiones incompatibles en $slug; no se modificaron.");
                    }
                    $limits = (array) $rows->first()->limits;
                    if ($repairLocal && $key === 'unlimited' && $limits === ['active_customers' => 1000]) {
                        $this->command?->info("Reparación local de $slug: ".$contractCount.' contratos asociados conservados.');
                        $rows->first()->update(['limits' => ['active_customers' => null]]);
                    } elseif ($limits !== ['active_customers' => $fields['capacity']]) {
                        throw new RuntimeException("Capacidad incompatible en $slug; no se modificaron contratos ni catálogo.");
                    }
                }
                $this->command?->info("$slug: precio existente $plan->price MXN conservado; ".$contractCount.' contratos asociados.');
            }
        });
    }
}
