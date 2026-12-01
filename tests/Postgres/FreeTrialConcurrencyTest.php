<?php

namespace Tests\Postgres;

use App\Models\CommercialSolution;
use App\Models\Organization;
use App\Models\Plan;
use App\Services\CommercialCapabilities;
use App\Services\CommercialCatalogInitializer;
use App\Services\FreeTrial;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class FreeTrialConcurrencyTest extends TestCase
{
    public function test_concurrent_trial_selection_and_verified_payment_are_unique(): void
    {
        $this->assertSame('pgsql', DB::getDriverName());
        $this->assertSame('acerca_test', DB::selectOne('SELECT current_database() AS name')->name);
        $schema = 'billing_test_'.bin2hex(random_bytes(6));
        $original = config('database.connections.pgsql');
        DB::statement('CREATE SCHEMA "'.$schema.'"');
        try {
            config(['database.connections.pgsql.search_path' => $schema]);
            DB::purge('pgsql');
            $this->assertSame($schema, DB::selectOne('SELECT current_schema() AS name')->name);
            $this->assertSame(0, Artisan::call('migrate', ['--database' => 'pgsql', '--force' => true]));
            foreach (CommercialCapabilities::CATALOG as $slug => $fields) {
                CommercialSolution::create(['slug' => $slug] + $fields);
            }
            app(CommercialCatalogInitializer::class)->initializeOffers();
            app(CommercialCatalogInitializer::class)->initializeTrialLaunchOffers(true);
            $organization = Organization::create(['name' => 'Ficticio concurrente', 'slug' => 'trial-concurrent']);
            $this->assertSame(['ok', 'rejected'], $this->race($schema, $organization, ['action' => 'start']));
            $trial = $organization->subscriptions()->where('is_free_trial', true)->sole();
            $this->assertSame(1, $organization->subscriptions()->count());
            $plan = Plan::where('slug', 'basico')->first();
            $this->assertSame(['ok', 'ok'], $this->race($schema, $organization, ['action' => 'select', 'plan_id' => $plan->id]));
            $selected = $organization->subscriptions()->whereNotNull('trial_subscription_id')->sole();
            $this->assertSame('399.00', $selected->amount);
            $this->assertSame(5, $selected->solutions()->count());
            $this->assertSame(1, $selected->solutions()->whereHas('commercialSolution', fn ($q) => $q->where('slug', 'appointments'))->sole()->limits->staff_count);
            $this->assertSame(0, $selected->charges()->count());
            $charge = \Tests\Fixtures\HistoricalTrialChargeFixture::create($selected);
            $payment = ['amount' => $selected->amount, 'paid_at' => now()->toIso8601String(), 'payment_method' => 'mercadopago',
                'concept' => 'Ficticio', 'provider' => 'mercadopago', 'provider_environment' => 'sandbox', 'provider_account_id' => 'fixture',
                'provider_payment_id' => 'same-verified-payment', 'provider_status' => 'approved', 'provider_updated_at' => now()->toIso8601String()];
            $this->assertSame(['ok', 'ok'], $this->race($schema, $organization, ['action' => 'pay', 'charge_id' => $charge->id, 'payment' => $payment]));
            $this->assertSame(1, DB::table('charges')->count());
            $this->assertSame(1, DB::table('payments')->count());
            $this->assertSame($trial->id, $organization->fresh()->currentSubscription->id);
            $this->assertTrue($charge->fresh()->period_start->eq($trial->trial_ends_at));
            $this->assertFalse($trial->fresh()->is_current);
            $this->assertTrue($selected->fresh()->is_current);
        } finally {
            while (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
            if (preg_match('/\Abilling_test_[a-f0-9]{12}\z/', $schema)) {
                DB::statement('DROP SCHEMA "'.$schema.'" CASCADE');
            }
            config(['database.connections.pgsql' => $original]);
            DB::purge('pgsql');
        }
    }

    private function race(string $schema, Organization $organization, array $input): array
    {
        $workers = [];
        $names = [];
        DB::beginTransaction();
        Organization::whereKey($organization->id)->lockForUpdate()->firstOrFail();
        try {
            foreach ([1, 2] as $number) {
                $names[] = $name = $schema.'_worker_'.$number;
                $connection = config('database.connections.pgsql');
                $connection['application_name'] = $name;
                $worker = new Process([PHP_BINARY, base_path('tests/Support/free-trial-worker.php')], base_path(), ['APP_ENV' => 'testing']);
                $worker->setInput(json_encode($input + ['connection' => $connection, 'organization_id' => $organization->id, 'now' => now()->toIso8601String()], JSON_THROW_ON_ERROR));
                $worker->setTimeout(25)->start();
                $workers[] = $worker;
            }
            $waiting = 0;
            $deadline = microtime(true) + 15;
            while ($waiting < 2 && microtime(true) < $deadline) {
                DB::select('SELECT pg_stat_clear_snapshot()');
                $waiting = (int) DB::selectOne("SELECT count(*) AS total FROM pg_stat_activity WHERE application_name IN (?, ?) AND wait_event_type = 'Lock'", $names)->total;
                if ($waiting < 2) {
                    usleep(50000);
                }
            }
            $this->assertSame(2, $waiting, 'Both processes must contend on the organization lock.');
            DB::commit();
            $results = [];
            foreach ($workers as $worker) {
                $this->assertSame(0, $worker->wait(), $worker->getErrorOutput());
                $results[] = json_decode($worker->getOutput(), true, 512, JSON_THROW_ON_ERROR)['result'];
            }
            sort($results);

            return $results;
        } finally {
            while (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
            foreach ($workers as $worker) {
                if ($worker->isRunning()) {
                    $worker->stop();
                }
            }
        }
    }
}
