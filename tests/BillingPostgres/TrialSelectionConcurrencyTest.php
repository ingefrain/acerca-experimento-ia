<?php

namespace Tests\BillingPostgres;

use App\Models\CommercialSolution;
use App\Models\Organization;
use App\Models\Plan;
use App\Services\CommercialCapabilities;
use App\Services\CommercialTerms;
use App\Services\FreeTrial;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class TrialSelectionConcurrencyTest extends TestCase
{
    public function test_competing_replacements_are_serialized_and_history_is_preserved(): void
    {
        $this->competingChanges(false);
    }

    public function test_competing_evaluation_changes_preserve_dates_and_future_selection(): void
    {
        $this->competingChanges(true);
    }

    private function competingChanges(bool $evaluation): void
    {
        $this->assertSame('pgsql', DB::getDriverName());
        $this->assertSame('acerca_test', DB::selectOne('SELECT current_database() AS name')->name);
        $schema = 'billing_test_'.bin2hex(random_bytes(6));
        $original = config('database.connections.pgsql');
        $workers = [];
        DB::statement('CREATE SCHEMA "'.$schema.'"');
        try {
            config(['database.connections.pgsql.search_path' => $schema]);
            DB::purge('pgsql');
            $this->assertSame($schema, DB::selectOne('SELECT current_schema() AS name')->name);
            $this->assertSame(0, Artisan::call('migrate', ['--database' => 'pgsql', '--force' => true]));
            foreach (CommercialCapabilities::CATALOG as $slug => $fields) {
                CommercialSolution::create(['slug' => $slug] + $fields);
            }
            $organization = Organization::create(['name' => 'Prueba concurrente', 'slug' => 'prueba-concurrente']);
            $plans = [];
            for ($i = 1; $i <= 3; $i++) {
                $plan = Plan::create(['name' => 'Plan '.$i, 'slug' => 'plan-'.$i, 'price' => $i * 100,
                    'currency' => 'MXN', 'billing_interval' => 'monthly', 'is_active' => true]);
                $plan->solutions()->create(['commercial_solution_id' => CommercialSolution::where('slug', 'leads')->value('id'), 'limits' => []]);
                $plans[] = $plan;
            }
            $trial = $evaluation ? app(FreeTrial::class)->start($organization, $plans[0]->id)
                : \Tests\Fixtures\HistoricalTrialFixture::start($organization);
            $previous = app(FreeTrial::class)->select($organization, $plans[0]->id);
            $futureBefore = $previous->getAttributes();
            DB::beginTransaction();
            DB::table('organizations')->where('id', $organization->id)->lockForUpdate()->first();
            $names = [];
            foreach ([1, 2] as $i) {
                $name = 'trial_replace_'.$i.'_'.bin2hex(random_bytes(4));
                $names[] = $name;
                $connection = config('database.connections.pgsql');
                $connection['application_name'] = $name;
                $worker = new Process([PHP_BINARY, base_path('tests/Support/trial-selection-worker.php')], base_path(), ['APP_ENV' => 'testing']);
                $worker->setInput(json_encode(['connection' => $connection, 'organization_id' => $organization->id,
                    'plan_id' => $plans[$i]->id, 'previous_id' => $previous->id, 'evaluation' => $evaluation], JSON_THROW_ON_ERROR));
                $worker->setTimeout(25)->start();
                $workers[] = $worker;
            }
            $waiting = 0;
            $deadline = microtime(true) + 15;
            while ($waiting < 2 && microtime(true) < $deadline) {
                DB::select('SELECT pg_stat_clear_snapshot()');
                $waiting = (int) DB::selectOne("SELECT count(*) AS total FROM pg_stat_activity WHERE application_name IN (?, ?) AND wait_event_type = 'Lock'", $names)->total;
                if ($waiting < 2) usleep(50000);
            }
            $this->assertSame(2, $waiting, 'Both replacements must contend on the organization row.');
            DB::commit();
            $results = [];
            foreach ($workers as $worker) {
                $this->assertSame(0, $worker->wait(), $worker->getErrorOutput());
                $results[] = json_decode($worker->getOutput(), true, 512, JSON_THROW_ON_ERROR)['result'];
            }
            sort($results);
            $this->assertSame(['selected', 'stale'], $results);
            $this->assertSame(0, DB::table('charges')->where('status', 'pending')->count());
            $this->assertSame(0, DB::table('charges')->where('status', 'cancelled')->count());
            $this->assertSame(1, DB::table('subscriptions')->whereNotNull('trial_subscription_id')->where('status', '!=', 'cancelled')->count());
            $this->assertSame('trial', $trial->fresh()->status);
            $this->assertTrue($trial->fresh()->trial_ends_at->eq($trial->trial_ends_at));
            $this->assertSame($evaluation ? 2 : 1, DB::table('organization_notes')->count());
            if ($evaluation) {
                $this->assertSame($futureBefore, $previous->fresh()->getAttributes());
                $this->assertSame(2, $trial->fresh()->trial_offer_revision);
            }
        } finally {
            while (DB::transactionLevel() > 0) DB::rollBack();
            foreach ($workers as $worker) if ($worker->isRunning()) $worker->stop();
            DB::statement('DROP SCHEMA "'.$schema.'" CASCADE');
            config(['database.connections.pgsql' => $original]);
            DB::purge('pgsql');
        }
    }
}
