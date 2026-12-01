<?php

namespace Tests\Postgres;


use App\Models\Organization;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class ProductSheetConcurrencyTest extends TestCase
{
    public function test_two_concurrent_publications_cannot_exceed_capacity(): void
    {
        $this->assertSame('pgsql', DB::getDriverName());
        $schema = 'agenda_test_'.bin2hex(random_bytes(6));
        $original = config('database.connections.pgsql');
        $workers = [];
        DB::statement('CREATE SCHEMA "'.$schema.'"');

        try {
            config(['database.connections.pgsql.search_path' => $schema]);
            DB::purge('pgsql');
            $this->assertSame($schema, DB::selectOne('SELECT current_schema() AS name')->name);
            $this->assertSame(0, Artisan::call('migrate', ['--database' => 'pgsql', '--force' => true]));
            $organization = Organization::create(['name' => 'Concurrent test', 'slug' => 'concurrent-test']);
            $solution = \App\Models\CommercialSolution::create(['slug' => 'product-sheets'] + \App\Services\CommercialCapabilities::CATALOG['product-sheets']);
            $plan = \App\Models\Plan::create(['slug' => 'fichas-test', 'name' => 'Fichas', 'price' => 99, 'currency' => 'MXN', 'billing_interval' => 'monthly']);
            $contract = $organization->subscriptions()->create(['plan_id' => $plan->id, 'status' => 'active', 'starts_at' => now(), 'amount' => 99, 'currency' => 'MXN', 'billing_interval' => 'monthly']);
            $contract->forceFill(['commercial_terms_confirmed_at' => now()])->save();
            $contract->solutions()->create(['commercial_solution_id' => $solution->id, 'solution_name_snapshot' => $solution->name, 'limits' => ['active_product_sheets' => 100]]);
            for ($i=0;$i<99;$i++) \App\Models\Microsite::create(['organization_id'=>$organization->id,'kind'=>'product','is_active'=>true,'slug'=>'fixture-'.$i,'title'=>'Ficha '.$i]);
            $now = now()->toImmutable();
            $data = ['organization_id'=>$organization->id,'title'=>'Ficha concurrente','kind'=>'product','is_active'=>true];

            // Keep both processes waiting on the same real PostgreSQL lock.
            DB::beginTransaction();
            Organization::whereKey($organization->id)->lockForUpdate()->firstOrFail();
            $names = [];
            foreach (range(1, 2) as $number) {
                $names[] = $name = $schema.'_worker_'.$number;
                $connection = config('database.connections.pgsql');
                $connection['application_name'] = $name;
                $worker = new Process([PHP_BINARY, base_path('tests/Support/product-sheet-worker.php')], base_path(), ['APP_ENV' => 'testing']);
                // Credentials travel through stdin, never command arguments or files.
                $worker->setInput(json_encode(['connection' => $connection, 'now' => $now->toIso8601String(), 'organization_id' => $organization->id, 'page' => $data + ['slug'=>'worker-'.$number]], JSON_THROW_ON_ERROR));
                $worker->setTimeout(20)->start();
                $workers[] = $worker;
            }
            $waiting = 0;
            $deadline = microtime(true) + 12;
            while ($waiting < 2 && microtime(true) < $deadline) {
                DB::select('SELECT pg_stat_clear_snapshot()');
                $waiting = (int) DB::selectOne("SELECT count(*) AS total FROM pg_stat_activity WHERE application_name IN (?, ?) AND wait_event_type = 'Lock'", $names)->total;
                if ($waiting < 2) {
                    usleep(50000);
                }
            }
            $this->assertSame(2, $waiting, 'Both independent processes must be waiting concurrently on a PostgreSQL lock.');
            DB::commit();
            $results = [];
            foreach ($workers as $worker) {
                $this->assertSame(0, $worker->wait(), 'Product sheet worker failed.');
                $results[] = json_decode($worker->getOutput(), true, 512, JSON_THROW_ON_ERROR);
            }
            $statuses = array_column($results, 'result');
            sort($statuses);
            $this->assertSame(['created', 'rejected'], $statuses);
            $this->assertSame(100, \App\Models\Microsite::where('kind','product')->where('is_active',true)->count());
            $rejected = collect($results)->firstWhere('result', 'rejected');
            $this->assertSame(['is_active'], $rejected['errors']);
        } finally {
            while (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
            foreach ($workers as $worker) {
                if ($worker->isRunning()) {
                    $worker->stop();
                }
            }
            // Only this randomly named test schema is removed; public is untouched.
            if (preg_match('/\Aagenda_test_[a-f0-9]{12}\z/', $schema)) {
                DB::statement('DROP SCHEMA "'.$schema.'" CASCADE');
            }
            config(['database.connections.pgsql' => $original]);
            DB::purge('pgsql');
        }
    }
}
