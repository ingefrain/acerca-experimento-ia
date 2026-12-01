<?php

namespace Tests\BillingPostgres;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class SupportRequestConcurrencyTest extends TestCase
{
    public function test_duplicate_submissions_wait_on_the_organization_and_create_one_request(): void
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
            $organization = Organization::create(['name' => 'Soporte ficticio concurrente', 'slug' => 'soporte-concurrente']);
            $user = User::factory()->create();
            $organization->users()->attach($user, ['role' => 'organization_admin', 'is_active' => true]);
            $payload = ['type' => 'question', 'area' => 'system', 'subject' => 'Prueba concurrente',
                'description' => 'Datos ficticios de prueba concurrente.', 'submission_token' => (string) Str::uuid(), 'origin' => 'dashboard'];
            DB::beginTransaction();
            DB::table('organizations')->where('id', $organization->id)->lockForUpdate()->first();
            $names = [];
            for ($i = 0; $i < 2; $i++) {
                $connection = config('database.connections.pgsql');
                $connection['application_name'] = $names[] = 'support_submit_'.bin2hex(random_bytes(4));
                $worker = new Process([PHP_BINARY, base_path('tests/Support/support-submission-worker.php')], base_path(), ['APP_ENV' => 'testing']);
                $worker->setInput(json_encode(['connection' => $connection, 'organization_id' => $organization->id, 'user_id' => $user->id, 'payload' => $payload]));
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
            $this->assertSame(2, $waiting);
            DB::commit();
            $results = [];
            foreach ($workers as $worker) {
                $this->assertSame(0, $worker->wait(), $worker->getErrorOutput());
                $results[] = json_decode($worker->getOutput(), true, 512, JSON_THROW_ON_ERROR);
            }
            $this->assertSame($results[0], $results[1]);
            $this->assertSame(1, DB::table('support_requests')->count());
            $this->assertSame(0, DB::table('jobs')->count());
            $this->assertSame(0, DB::table('charges')->count());
        } finally {
            while (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
            foreach ($workers as $worker) {
                if ($worker->isRunning()) {
                    $worker->stop();
                }
            }
            DB::statement('DROP SCHEMA "'.$schema.'" CASCADE');
            config(['database.connections.pgsql' => $original]);
            DB::purge('pgsql');
        }
    }
}
