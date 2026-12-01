<?php

namespace Tests\Postgres;

use App\Models\CommercialSolution;
use App\Models\LoyaltyCard;
use App\Models\LoyaltyCustomer;
use App\Models\LoyaltyProgram;
use App\Models\LoyaltyReward;
use App\Models\LoyaltyVisit;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\User;
use App\Services\CommercialCapabilities;
use App\Services\LoyaltyOperations;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class LoyaltyConcurrencyTest extends TestCase
{
    public function test_real_connections_serialize_retry_distinct_visits_cycles_and_double_redemption(): void
    {
        $this->assertSame('pgsql', DB::getDriverName());
        $original = config('database.connections.pgsql');
        $this->assertContains($original['host'], ['127.0.0.1', 'localhost', '::1']);
        $this->assertSame('testing', app()->environment());
        $schema = 'loyalty_test_'.bin2hex(random_bytes(6));
        DB::statement('CREATE SCHEMA "'.$schema.'"');
        try {
            config(['database.connections.pgsql.search_path' => $schema]);
            DB::purge('pgsql');
            $this->assertSame($schema, DB::selectOne('SELECT current_schema() AS name')->name);
            $this->assertSame(0, Artisan::call('migrate', ['--database' => 'pgsql', '--force' => true]));
            $org = Organization::create(['name' => 'Fixture concurrente', 'slug' => 'fixture']);
            $user = User::factory()->create();
            $customer = LoyaltyCustomer::create(['organization_id' => $org->id, 'name' => 'Ana', 'phone_normalized' => '3312345678']);
            $publicToken = bin2hex(random_bytes(32));
            $customer->forceFill(['public_token' => $publicToken])->save();
            foreach (['invalid' => '23514', 'duplicate' => '23505'] as $operation => $sqlState) {
                try {
                    DB::transaction(function () use ($operation, $customer, $org, $publicToken) {
                        if ($operation === 'invalid') {
                            DB::table('loyalty_customers')->where('id', $customer->id)->update(['public_token' => 'not-a-secure-token']);
                        } else {
                            LoyaltyCustomer::create(['organization_id' => $org->id, 'name' => 'Ficticio', 'phone_normalized' => '0000000099'])
                                ->forceFill(['public_token' => $publicToken])->save();
                        }
                    });
                    $this->fail('Expected token constraint rejection.');
                } catch (\Illuminate\Database\QueryException $error) {
                    $this->assertSame($sqlState, $error->errorInfo[0]);
                }
            }
            $this->assertSame($publicToken, $customer->fresh()->public_token);
            $program = LoyaltyProgram::create(['organization_id' => $org->id, 'visits_required' => 2]);
            $program->milestones()->create(['organization_id' => $org->id, 'position' => 2, 'description' => 'Servicio gratuito']);
            $data = ['organization_id' => $org->id, 'customer_id' => $customer->id, 'user_id' => $user->id, 'operation' => 'visit'];
            $key = (string) Str::uuid();
            $results = $this->contend($schema, $data, [$key, $key]);
            $this->assertSame($results[0]['id'], $results[1]['id']);
            $this->assertSame(1, LoyaltyVisit::count());
            $this->assertSame(1, LoyaltyCard::count());
            $results = $this->contend($schema, $data + ['confirmed_visit_id' => LoyaltyVisit::first()->id], [(string) Str::uuid(), (string) Str::uuid()]);
            $statuses = array_column($results, 'result');
            sort($statuses);
            $this->assertSame(['ok', 'rejected'], $statuses, 'A stale confirmation must not authorize another simultaneous visit.');
            $this->assertSame(2, LoyaltyVisit::count());
            $nextKey = (string) Str::uuid();
            $this->contend($schema, $data + ['confirmed_visit_id' => LoyaltyVisit::orderByDesc('id')->first()->id], [$nextKey, $nextKey]);
            $this->assertSame(3, LoyaltyVisit::count());
            $this->assertSame([2, 1], LoyaltyCard::orderBy('cycle')->pluck('visits_count')->all());
            $this->assertSame(1, LoyaltyReward::count());
            $reward = LoyaltyReward::firstOrFail();
            $results = $this->contend($schema, array_replace($data, ['operation' => 'redeem', 'reward_id' => $reward->id]), [(string) Str::uuid(), (string) Str::uuid()]);
            $statuses = array_column($results, 'result');
            sort($statuses);
            $this->assertSame(['ok', 'rejected'], $statuses);
            $this->assertNotNull($reward->fresh()->redeemed_at);
            $date = $reward->fresh()->redeemed_at;
            $key = $reward->fresh()->redemption_idempotency_key;
            $this->contend($schema, array_replace($data, ['operation' => 'redeem', 'reward_id' => $reward->id]), [$key, $key]);
            $this->assertEquals($date, $reward->fresh()->redeemed_at);
            $visit = LoyaltyVisit::orderByDesc('id')->firstOrFail();
            $results = $this->contend($schema, array_replace($data, ['operation' => 'void', 'visit_id' => $visit->id]), [(string) Str::uuid(), (string) Str::uuid()]);
            $this->assertSame(['ok', 'ok'], array_column($results, 'result'));
            $this->assertNotNull($visit->fresh()->voided_at);
            $this->assertSame([2, 0], LoyaltyCard::orderBy('cycle')->pluck('visits_count')->all());
            $operations = app(LoyaltyOperations::class);
            $replacement = $operations->visit($org->id, $customer->id, $user->id, (string) Str::uuid(), $reward->loyalty_visit_id);
            $completed = $operations->visit($org->id, $customer->id, $user->id, (string) Str::uuid(), $replacement->id);
            $pending = $completed->reward;
            $race = array_replace($data, ['visit_id' => $completed->id, 'reward_id' => $pending->id]);
            $results = $this->contend($schema, $race, [(string) Str::uuid(), (string) Str::uuid()], ['void', 'redeem']);
            $statuses = array_column($results, 'result');
            sort($statuses);
            $this->assertSame(['ok', 'rejected'], $statuses);
            $this->assertFalse($pending->fresh()->invalidated_at !== null && $pending->fresh()->redeemed_at !== null);
            $this->assertSame($completed->fresh()->voided_at ? 1 : 2, $completed->card->fresh()->visits_count);
            $solution = CommercialSolution::create(['slug' => 'loyalty'] + CommercialCapabilities::CATALOG['loyalty']);
            $plan = Plan::create(['name' => 'Capacidad ficticia', 'slug' => 'capacity', 'price' => 99, 'billing_interval' => 'monthly', 'currency' => 'MXN']);
            $subscription = $org->subscriptions()->create(['plan_id' => $plan->id, 'status' => 'active', 'starts_at' => now(), 'renews_at' => now()->addMonth(), 'amount' => 99, 'billing_interval' => 'monthly', 'currency' => 'MXN']);
            $subscription->forceFill(['commercial_terms_confirmed_at' => now()])->save();
            $subscription->solutions()->create(['commercial_solution_id' => $solution->id, 'solution_name_snapshot' => $solution->name, 'limits' => ['active_customers' => 500]]);
            $level = $solution->levels()->create(['key' => 'essential', 'name' => 'Esencial', 'metric' => 'active_customers', 'capacity' => 500, 'monthly_price' => 99]);
            foreach ([['loyalty_included_price' => 99, 'loyalty_supplement' => null], ['loyalty_included_price' => 99, 'loyalty_supplement' => -1]] as $invalid) {
                DB::beginTransaction();
                try {
                    DB::table('subscription_solutions')->where('subscription_id', $subscription->id)->update($invalid);
                    $this->fail('Database must reject invalid agreed prices');
                } catch (\Illuminate\Database\QueryException $error) {
                    $this->assertSame('23514', $error->errorInfo[0]);
                } finally { DB::rollBack(); }
            }
            DB::beginTransaction();
            try {
                DB::table('commercial_service_levels')->insert(['commercial_solution_id' => $solution->id, 'key' => $level->key,
                    'name' => 'Duplicado', 'metric' => 'active_customers', 'capacity' => 500, 'monthly_price' => 99]);
                $this->fail('Database must reject duplicate service levels');
            } catch (\Illuminate\Database\QueryException $error) { $this->assertSame('23505', $error->errorInfo[0]); }
            finally { DB::rollBack(); }
            $rows = [];
            for ($i = 0; $i < 498; $i++) {
                $rows[] = ['organization_id' => $org->id, 'name' => 'Ficticio '.$i, 'phone_normalized' => '000'.str_pad((string) $i, 7, '0', STR_PAD_LEFT), 'is_active' => true, 'created_at' => now(), 'updated_at' => now()];
            }
            DB::table('loyalty_customers')->insert($rows);
            $results = $this->contend($schema, array_replace($data, ['operation' => 'register']), ['0000000500', '0000000501']);
            $statuses = array_column($results, 'result');
            sort($statuses);
            $this->assertSame(['ok', 'rejected'], $statuses);
            $this->assertSame(500, LoyaltyCustomer::where('organization_id', $org->id)->where('is_active', true)->count());
            $org->users()->attach($user, ['role' => 'organization_admin', 'is_active' => true]);
            $this->actingAs($user);
            $this->get('/admin/loyalty/cleanup?activity=none')->assertOk()->assertSee('Ficticio 0');
            $this->get('/admin/loyalty/capacity')->assertOk()->assertSee('500')->assertSee('100%');
        } finally {
            while (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
            // Remove only this run's isolated fixture schema, never public.
            if (preg_match('/\Aloyalty_test_[a-f0-9]{12}\z/', $schema)) {
                DB::statement('DROP SCHEMA "'.$schema.'" CASCADE');
            }
            config(['database.connections.pgsql' => $original]);
            DB::purge('pgsql');
        }
    }

    private function contend(string $schema, array $data, array $keys, array $operations = []): array
    {
        $workers = [];
        $names = [];
        try {
            DB::beginTransaction();
            Organization::whereKey($data['organization_id'])->lockForUpdate()->firstOrFail();
            foreach ($keys as $index => $key) {
                $names[] = $name = $schema.'_worker_'.$index;
                $connection = config('database.connections.pgsql');
                $connection['application_name'] = $name;
                $worker = new Process([PHP_BINARY, base_path('tests/Support/loyalty-operation-worker.php')], base_path(), ['APP_ENV' => 'testing']);
                $worker->setInput(json_encode(array_replace($data, ['operation' => $operations[$index] ?? $data['operation'], 'connection' => $connection, 'key' => $key]), JSON_THROW_ON_ERROR));
                $worker->setTimeout(30)->start();
                $workers[] = $worker;
            }
            $waiting = 0;
            $deadline = microtime(true) + 20;
            while ($waiting < 2 && microtime(true) < $deadline) {
                DB::select('SELECT pg_stat_clear_snapshot()');
                $waiting = (int) DB::selectOne("SELECT count(*) AS total FROM pg_stat_activity WHERE application_name IN (?, ?) AND wait_event_type = 'Lock'", $names)->total;
                if ($waiting < 2) {
                    usleep(50000);
                }
            }
            $this->assertSame(2, $waiting, 'Both independent connections must contend on a real lock.');
            DB::commit();
            $results = [];
            foreach ($workers as $worker) {
                $this->assertSame(0, $worker->wait(), 'Loyalty worker failed: '.$worker->getErrorOutput());
                $results[] = json_decode($worker->getOutput(), true, 512, JSON_THROW_ON_ERROR);
            }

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
