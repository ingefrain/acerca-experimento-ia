<?php

namespace Database\Seeders;

use App\Models\CommercialSolution;
use App\Models\LoyaltyCustomer;
use App\Models\LoyaltyProgram;
use App\Models\Organization;
use App\Models\User;
use App\Services\CommercialCapabilities;
use App\Services\LoyaltyOperations;
use App\Services\LoyaltyProgramConfiguration;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class LoyaltyDemoSeeder extends Seeder
{
    // The same two explicit fixtures used by SaasDemoSeeder; never all organizations.
    public function run(array $organizationSlugs = ['barberia-acerca', 'cafe-acerca']): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('LoyaltyDemoSeeder sólo se permite en local/testing.');
        }
        if (app()->environment('local')) {
            $connection = config('database.connections.'.config('database.default'));
            if (($connection['driver'] ?? null) !== 'pgsql' || ($connection['database'] ?? null) !== 'acerca_dev'
                || ! in_array($connection['host'] ?? null, ['127.0.0.1', 'localhost', '::1'], true)
                || ! empty($connection['url']) || ! empty($connection['read']) || ! empty($connection['write'])) {
                throw new RuntimeException('Los fixtures locales requieren PostgreSQL local acerca_dev.');
            }
        }
        $fixtureOwners = ['barberia-acerca' => 'barberia@example.test', 'cafe-acerca' => 'cafe@example.test'];
        if (! $organizationSlugs || array_diff($organizationSlugs, array_keys($fixtureOwners))) {
            throw new RuntimeException('Selecciona únicamente organizaciones del SaasDemoSeeder.');
        }
        $actor = User::where('is_super_admin', true)->where('is_active', true)->firstOrFail();
        $base = CarbonImmutable::now()->startOfDay()->addHours(12);
        DB::transaction(function () use ($organizationSlugs, $fixtureOwners, $actor, $base) {
            foreach (array_unique($organizationSlugs) as $slug) {
                $org = Organization::where('slug', $slug)->whereHas('users', fn ($query) => $query->where('email', $fixtureOwners[$slug]))->lockForUpdate()->firstOrFail();
                $program = LoyaltyProgram::where('organization_id', $org->id)->first();
                if (! $program) {
                    $program = app(LoyaltyProgramConfiguration::class)->save($org, [
                        'name' => 'Clientes frecuentes', 'primary_color' => '#7C3AED', 'visits_required' => 10,
                        'milestones' => [['position' => 5, 'description' => '50% de descuento ficticio'], ['position' => 10, 'description' => 'Servicio gratuito ficticio']],
                    ]);
                }
                if ($program->visits_required < 2 || ! $program->milestones()->exists()) {
                    throw new RuntimeException('El programa existente necesita al menos dos visitas y una recompensa; no se modificó.');
                }
                $subscription = $org->currentSubscription;
                if (! $subscription) {
                    throw new RuntimeException('La organización demo necesita su suscripción existente.');
                }
                $solution = CommercialSolution::firstOrCreate(['slug' => 'loyalty'], CommercialCapabilities::CATALOG['loyalty']);
                $subscription->solutions()->firstOrCreate(['commercial_solution_id' => $solution->id], ['solution_name_snapshot' => $solution->name, 'limits' => ['active_customers' => 500]]);
                if (! $subscription->commercial_terms_confirmed_at) {
                    $subscription->forceFill(['commercial_terms_confirmed_at' => $base->subMonth(), 'commercial_terms_confirmed_by' => $actor->id])->save();
                }
                for ($index = 1; $index <= 30; $index++) {
                    $group = match (true) {
                        $index <= 5 => 'Sin visitas', $index <= 20 => 'Visitas parciales', $index <= 25 => 'Tarjeta completada', default => 'Varios ciclos'
                    };
                    $name = sprintf('Consumidor ficticio %02d · %s', $index, $group);
                    // A national number starting with 000 is not an assignable Mexican subscriber number.
                    $phone = sprintf('00000000%02d', $index);
                    $customer = LoyaltyCustomer::where('organization_id', $org->id)->where('phone_normalized', $phone)->first();
                    if ($customer) {
                        if ($customer->name !== $name) {
                            throw new RuntimeException('Teléfono de fixture ocupado; no se sobrescribió el cliente existente.');
                        }

                        // Preserve all progress and redemptions made while testing.
                        continue;
                    }
                    $customer = LoyaltyCustomer::create(['organization_id' => $org->id, 'name' => $name, 'phone_normalized' => $phone]);
                    // A few new fixture consumers cover empty, partial, complete and multiple cycles.
                    // Existing consumers (including revoked links) are never overwritten on a repeat run.
                    if (in_array($index, [1, 8, 21, 26], true)) {
                        $customer->forceFill(['public_token' => bin2hex(random_bytes(32))])->save();
                    }
                    $total = $program->visits_required;
                    $visits = match (true) {
                        $index <= 5 => 0, $index <= 20 => ($index - 6) % ($total - 1) + 1, $index <= 25 => $total, default => 2 * $total + ($index - 26) % ($total - 1) + 1
                    };
                    for ($step = 1; $step <= $visits; $step++) {
                        $date = $base->subDays($visits - $step + 2)->addMinutes($index);
                        $this->at($date, function () use ($org, $customer, $actor) {
                            // Rewards are applied by the visit operation; there is no separate demo redemption step.
                            app(LoyaltyOperations::class)->visit($org->id, $customer->id, $actor->id, (string) Str::uuid());
                        });
                    }
                }
                $this->command?->line($slug.': 30 consumidores de fixture disponibles (sin borrar ni reiniciar registros).');
            }
        });
    }

    private function at(CarbonImmutable $date, callable $callback): void
    {
        $mutable = Carbon::getTestNow();
        $immutable = CarbonImmutable::getTestNow();
        try {
            Carbon::setTestNow($date);
            CarbonImmutable::setTestNow($date);
            $callback();
        } finally {
            Carbon::setTestNow($mutable);
            CarbonImmutable::setTestNow($immutable);
        }
    }
}
