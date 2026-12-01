<?php

namespace Database\Seeders;

use App\Models\CommercialSolution;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\User;
use App\Services\BillingService;
use App\Services\CommercialCapabilities;
use App\Services\CommercialCatalogInitializer;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class SaasDemoSeeder extends Seeder
{
    public function run(bool $commercialOnly = false): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('SaasDemoSeeder sólo se permite en local/testing.');
        }
        if ($commercialOnly) {
            $this->commercialOffers(app(BillingService::class), true);
            return;
        }
        $internal = User::where('is_super_admin', true)->where('is_active', true)->first();
        if (! $internal) {
            throw new RuntimeException('Crea primero el administrador interno con AdminUserSeeder y ACERCA_ADMIN_PASSWORD.');
        }
        $this->call(AgendaDemoSeeder::class);
        $billing = app(BillingService::class);
        foreach ([['barberia-acerca', 'Barbería Acerca', 'pro', 'Pro', '799.00', 'active', 'appointments'], ['cafe-acerca', 'Café Acerca', 'basico', 'Básico', '399.00', 'expired', 'menu']] as [$slug,$name,$planSlug,$planName,$amount,$status,$solutionSlug]) {
            $organization = Organization::firstOrCreate(['slug' => $slug], ['name' => $name, 'is_active' => true]);
            $plan = Plan::firstOrCreate(['slug' => $planSlug], ['name' => $planName, 'price' => $amount, 'currency' => 'MXN', 'billing_interval' => 'monthly', 'is_active' => true]);
            // Explicit fixture inclusions for newly created demo offers only.
            if ($plan->wasRecentlyCreated) {
                $definitions = $planSlug === 'basico' ? CommercialCatalogInitializer::BASIC_SOLUTIONS : CommercialCatalogInitializer::PRO_SOLUTIONS;
                foreach ($definitions as $key => $limits) {
                    $solution = CommercialSolution::firstOrCreate(['slug' => $key], CommercialCapabilities::CATALOG[$key]);
                    $plan->solutions()->create(['commercial_solution_id' => $solution->id, 'limits' => $limits]);
                }
            }
            if (! $organization->subscriptions()->exists()) {
                $subscription = $billing->subscribe($organization, ['plan_id' => $plan->id, 'status' => $status, 'starts_at' => now()->subMonth()->toDateString(),
                    'renews_at' => now()->addDays(25)->toDateString(), 'ends_at' => $status === 'expired' ? now()->subDay()->toDateString() : null, 'notes' => 'Suscripción de demostración.']);
                $charge = $billing->charge($organization, ['subscription_id' => $subscription->id, 'amount' => $amount, 'due_date' => now()->subDays(5)->toDateString(), 'concept' => 'Cuota demo '.$planName]);
                if ($status === 'active') {
                    $billing->pay($charge, ['amount' => $amount, 'paid_at' => now()->subDay()->toDateString(), 'payment_method' => 'transfer', 'concept' => 'Pago de demostración', 'reference' => 'DEMO-'.$slug, 'idempotency_key' => (string) Str::uuid()], $internal->id);
                }
            }
            $email = ($slug === 'barberia-acerca' ? 'barberia' : 'cafe').'@example.test';
            $this->demoUser($organization, $email, 'Demo '.$name, 'organization_admin');
        }
        $barberia = Organization::where('slug', 'barberia-acerca')->firstOrFail();
        $this->demoUser($barberia, 'editor@example.test', 'Editor demo', 'organization_editor');
        $this->demoUser($barberia, 'viewer@example.test', 'Lectura demo', 'organization_viewer');
        $this->call(LoyaltyDemoSeeder::class);
        $this->commercialOffers($billing);
    }

    private function commercialOffers(BillingService $billing, bool $loyaltyFixtures = false): void
    {
        DB::transaction(function () use ($billing, $loyaltyFixtures) {
            $offers = app(CommercialCatalogInitializer::class)->initializeOffers(true, true);
            $keys = array_merge(array_keys(CommercialCatalogInitializer::OFFERS), ['basico', 'pro']);
            if ($loyaltyFixtures) { $keys = array_merge($keys, ['fidelizacion-esencial', 'fidelizacion-negocio', 'fidelizacion-ilimitado']); }
            foreach ($keys as $key) {
                $plan = $offers[$key] ?? Plan::where('slug', $key)->firstOrFail();
                if (in_array($key, ['basico', 'pro'])) {
                    $row = $plan->solutions()->whereHas('commercialSolution', fn ($q) => $q->where('slug', 'appointments'))->first();
                    if (($row?->limits->staff_count ?? null) !== ($key === 'basico' ? 1 : 10)) {
                        throw new RuntimeException("Inicializa primero las capacidades comerciales de $key; los fixtures no reparan paquetes existentes.");
                    }
                }
                $loyalty = ['fidelizacion-esencial' => 'essential', 'fidelizacion-negocio' => 'business', 'fidelizacion-ilimitado' => 'unlimited'][$key] ?? null;
                $slug = $loyalty ? 'demo-loyalty-'.$loyalty : 'demo-commercial-'.$key;
                $notes = $loyalty ? 'Fixture comercial de Fidelización' : 'Fixture de catálogo Menús y Agenda';
                $org = Organization::firstOrCreate(['slug' => $slug], ['name' => 'DEMO Comercial '.$plan->name, 'is_active' => true]);
                if (! $org->wasRecentlyCreated) {
                    $contract = $org->currentSubscription()->first();
                    if (! $contract || $contract->notes !== $notes || $contract->plan_id !== $plan->id) {
                        throw new RuntimeException("El identificador demo-commercial-$key está ocupado; no se sobrescribió.");
                    }
                    continue;
                }
                $billing->subscribe($org, ['plan_id' => $plan->id, 'status' => 'active', 'starts_at' => now()->toDateString(),
                    'renews_at' => now()->addMonthNoOverflow()->toDateString(), 'notes' => $notes]);
            }
        });
    }

    private function demoUser(Organization $organization, string $email, string $name, string $role): void
    {
        $user = User::where('email', $email)->first();
        if (! $user) {
            $password = Str::password(20);
            $user = User::create(['name' => $name, 'email' => $email, 'password' => $password]);
            $this->command?->line('Credencial local nueva: '.$email.' | '.$password);
        }
        $organization->users()->syncWithoutDetaching([$user->id => ['role' => $role, 'is_active' => true]]);
    }
}
