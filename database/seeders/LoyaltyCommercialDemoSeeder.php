<?php

namespace Database\Seeders;

use App\Models\CommercialSolution;
use App\Models\LoyaltyCustomer;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\User;
use App\Services\BillingService;
use App\Services\LoyaltyCommercial;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class LoyaltyCommercialDemoSeeder extends Seeder
{
    public function run(): void
    {
        $config = config('database.connections.'.config('database.default'));
        if (! app()->environment(['local', 'testing']) || (app()->environment('local') &&
            (($config['driver'] ?? '') !== 'pgsql' || ($config['database'] ?? '') !== 'acerca_dev'
            || ! in_array($config['host'] ?? '', ['localhost', '127.0.0.1', '::1'], true) || ! empty($config['url'])))) {
            throw new RuntimeException('Fixtures permitidos únicamente en testing o PostgreSQL local acerca_dev.');
        }
        DB::transaction(function () {
            (new LoyaltyCommercialCatalogSeeder)->run(app()->environment('local'));
            $this->call(SaasDemoSeeder::class);
            $actor = User::where('is_super_admin', true)->where('is_active', true)->firstOrFail();
            $commercial = app(LoyaltyCommercial::class);
            foreach (['barberia-acerca' => 'barberia@example.test', 'cafe-acerca' => 'cafe@example.test'] as $slug => $email) {
                $org = Organization::where('slug', $slug)->whereHas('users', fn ($q) => $q->where('email', $email))->firstOrFail();
                $solution = $commercial->solution($org->currentSubscription()->firstOrFail());
                if ($solution && ! array_key_exists('active_customers', (array) $solution->limits)) {
                    $commercial->initialize($org, 'essential', $actor->id);
                }
            }
            $package = Plan::where('slug', 'pro')->firstOrFail();
            $loyalty = CommercialSolution::where('slug', 'loyalty')->firstOrFail();
            $included = $package->solutions()->where('commercial_solution_id', $loyalty->id)->first();
            if (! $included || $commercial->includedTier($included) !== 'essential') {
                $package = Plan::firstOrCreate(['slug' => 'demo-loyalty-package'], ['name' => 'DEMO Paquete Fidelización y Agenda', 'price' => 799,
                    'currency' => 'MXN', 'billing_interval' => 'monthly', 'is_active' => true]);
                if ($package->wasRecentlyCreated) {
                    $package->solutions()->create(['commercial_solution_id' => $loyalty->id, 'limits' => ['active_customers' => 500]]);
                    $agenda = CommercialSolution::where('slug', 'appointments')->firstOrFail();
                    $package->solutions()->create(['commercial_solution_id' => $agenda->id, 'limits' => []]);
                } elseif ($package->name !== 'DEMO Paquete Fidelización y Agenda'
                    || $commercial->includedTier($package->solutions()->where('commercial_solution_id', $loyalty->id)->first()) !== 'essential') {
                    throw new RuntimeException('El identificador del paquete demo está ocupado; no se sobrescribió.');
                }
            }
            $scenarios = [
                'essential' => ['fidelizacion-esencial', null], 'business' => ['fidelizacion-negocio', null],
                'unlimited' => ['fidelizacion-ilimitado', null], 'package-business' => [$package->slug, 'business'],
                'package-unlimited' => [$package->slug, 'unlimited'], 'legacy' => [$package->slug, null], 'old-orders' => [$package->slug, 'business'],
            ];
            foreach ($scenarios as $key => [$planSlug, $tier]) {
                $slug = 'demo-loyalty-'.$key;
                $org = Organization::firstOrCreate(['slug' => $slug], ['name' => 'DEMO Fidelización '.$key, 'is_active' => true]);
                $subscription = $org->currentSubscription()->first();
                if (! $org->wasRecentlyCreated) {
                    if (! $subscription || $subscription->notes !== 'Fixture comercial de Fidelización') {
                        throw new RuntimeException("El identificador $slug está ocupado; no se sobrescribió.");
                    }
                    continue;
                }
                $plan = Plan::where('slug', $planSlug)->firstOrFail();
                $subscription = app(BillingService::class)->subscribe($org, ['plan_id' => $plan->id, 'status' => 'active',
                    'starts_at' => now()->subDays(10)->toDateString(), 'renews_at' => now()->addDays(20)->toDateString(), 'notes' => 'Fixture comercial de Fidelización']);
                if ($key === 'old-orders') {
                    app(BillingService::class)->charge($org, ['kind' => 'subscription', 'subscription_id' => $subscription->id,
                        'amount' => $subscription->amount, 'due_date' => now()->toDateString(), 'concept' => 'Orden ficticia anterior a mejora']);
                }
                if ($tier) { $commercial->changeTier($org, $tier); }
                if ($key === 'old-orders') {
                    app(BillingService::class)->charge($org, ['kind' => 'subscription', 'subscription_id' => $subscription->id,
                        'amount' => $commercial->monthlyCents($subscription) / 100, 'due_date' => now()->addMonth()->toDateString(), 'concept' => 'Orden ficticia posterior a mejora']);
                }
                if ($key === 'legacy') {
                    $row = $commercial->solution($subscription);
                    $row->update(['limits' => [], 'loyalty_tier' => null, 'loyalty_included_price' => null, 'loyalty_supplement' => null]);
                }
                // One non-contactable consumer per scenario suffices; retain the existing 60.
                LoyaltyCustomer::create(['organization_id' => $org->id, 'name' => 'Consumidor ficticio comercial', 'phone_normalized' => '0000000098']);
                app(\App\Services\LoyaltyProgramConfiguration::class)->save($org, ['name' => 'Programa ficticio comercial', 'primary_color' => '#7C3AED',
                    'visits_required' => 10, 'milestones' => [['position' => 5, 'description' => 'Recompensa ficticia intermedia'], ['position' => 10, 'description' => 'Recompensa ficticia final']]]);
                $org->users()->attach($actor->id, ['role' => 'organization_admin', 'is_active' => true]);
            }
        });
    }
}
