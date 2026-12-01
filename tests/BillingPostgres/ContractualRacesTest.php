<?php

namespace Tests\BillingPostgres;

use App\Models\BillingOperation;
use App\Models\Charge;
use App\Models\CommercialSolution;
use App\Models\Organization;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\Process;
use Tests\Support\MercadoPagoFixtures;
use Tests\TestCase;

class ContractualRacesTest extends TestCase
{
    use MercadoPagoFixtures;

    private function isolated(callable $test): void
    {
        $this->assertSame('1', getenv('ACERCA_BILLING_LAB'));
        $original = config('database.connections.pgsql');
        $schema = 'billing_test_'.bin2hex(random_bytes(6));
        DB::statement('CREATE SCHEMA "'.$schema.'"');
        config(['database.connections.pgsql.search_path' => $schema]);
        DB::purge('pgsql');
        try {
            $this->assertSame($schema, DB::selectOne('SELECT current_schema() name')->name);
            $this->assertSame(0, Artisan::call('migrate', ['--force' => true]));
            $test();
            fwrite(STDOUT, json_encode(['case' => $this->name(), 'schema' => $schema]).PHP_EOL);
        } finally {
            config(['database.connections.pgsql' => $original]);
            DB::purge('pgsql');
        }
    }

    private function manual(): array
    {
        $actor = User::factory()->superAdmin()->create();
        $org = Organization::create(['name' => 'Race', 'slug' => 'race']);
        $plan = Plan::create(['name' => 'Before', 'slug' => 'before', 'price' => 100, 'currency' => 'MXN', 'billing_interval' => 'monthly', 'is_active' => true]);
        $next = Plan::create(['name' => 'After', 'slug' => 'after', 'price' => 200, 'currency' => 'MXN', 'billing_interval' => 'monthly', 'is_active' => true]);
        $sol = CommercialSolution::create(['name' => 'Menu', 'slug' => 'menu', 'commercial_layer' => 'conversion']);
        $next->solutions()->create(['commercial_solution_id' => $sol->id, 'limits' => []]);
        $sub = $org->subscriptions()->create(['plan_id' => $plan->id, 'status' => 'active', 'is_current' => true, 'billing_mode' => 'manual', 'starts_at' => '2026-10-01 06:00:00', 'paid_through' => '2026-11-01 06:00:00', 'renews_at' => '2026-11-01 06:00:00', 'grace_ends_at' => '2026-11-11 06:00:00', 'amount' => 100, 'currency' => 'MXN', 'billing_interval' => 'monthly']);
        $charge = Charge::create(['organization_id' => $org->id, 'subscription_id' => $sub->id, 'kind' => 'subscription', 'amount' => 100, 'currency' => 'MXN', 'due_date' => '2026-11-01', 'status' => 'pending', 'concept' => 'Race renewal']);

        return ['org' => $org->id, 'sub' => $sub->id, 'charge' => $charge->id, 'actor' => $actor->id, 'plan' => $next->id, 'now' => '2026-11-01T05:59:59Z', 'key' => (string) Str::uuid()];
    }

    private function race(array $inputs): array
    {
        $barrier = random_int(1000000, 2000000000);
        $workers = [];
        $names = [];
        DB::select('SELECT pg_advisory_lock(?)', [$barrier]);
        try {
            foreach ($inputs as $i => $input) {
                $names[] = $name = 'contract_race_'.$barrier.'_'.$i;
                $input += ['name' => $name, 'barrier' => $barrier, 'connection' => config('database.connections.pgsql')];
                $w = new Process([PHP_BINARY, base_path('tests/Support/contract-race-worker.php')], base_path(), ['APP_ENV' => 'testing', 'ACERCA_BILLING_LAB' => '1']);
                $w->setInput(json_encode($input, JSON_THROW_ON_ERROR));
                $w->setTimeout(40)->start();
                $workers[] = $w;
            }
            $deadline = microtime(true) + 15;
            do {
                DB::select('SELECT pg_stat_clear_snapshot()');
                $waiting = DB::table('pg_stat_activity')->whereIn('application_name', $names)->where('wait_event_type', 'Lock')->count();
                if ($waiting === count($workers)) {
                    break;
                }usleep(20000);
            } while (microtime(true) < $deadline);
            $this->assertSame(count($workers), $waiting, 'All independent workers must reach the barrier');
            DB::select('SELECT pg_advisory_unlock(?)', [$barrier]);
            $results = [];
            foreach ($workers as $w) {
                $this->assertSame(0, $w->wait(), $w->getErrorOutput());
                $results[] = json_decode($w->getOutput(), true, flags: JSON_THROW_ON_ERROR);
            }
            fwrite(STDOUT, json_encode(['actions' => array_column($inputs, 'action'), 'results' => $results]).PHP_EOL);

            return $results;
        } finally {
            DB::select('SELECT pg_advisory_unlock(?)', [$barrier]);
            foreach ($workers as $w) {
                if ($w->isRunning()) {
                    $w->stop();
                }
            }
        }
    }

    public static function renewalBoundary(): array
    {
        return ['before_expiry' => ['2026-11-01T05:59:59Z'], 'after_expiry' => ['2026-11-01T06:00:01Z']];
    }

    #[DataProvider('renewalBoundary')]
    public function test_plan_replacement_cannot_discard_concurrent_paid_renewal(string $now): void
    {
        $this->isolated(function () use ($now) {
            $in = array_replace($this->manual(), ['now' => $now]);
            $this->race([$in + ['action' => 'pay'], $in + ['action' => 'change']]);
            $this->assertSame(1, Payment::count());
            $this->assertSame($in['sub'], Subscription::where('is_current', true)->sole()->id);
            $this->assertSame('2026-12-01', Subscription::findOrFail($in['sub'])->paid_through->toDateString());
        });
    }

    public function test_cancellation_and_renewal_preserve_money_and_end_at_paid_boundary(): void
    {
        $this->isolated(function () {
            $in = $this->manual();
            $this->race([$in + ['action' => 'pay'], $in + ['action' => 'cancel']]);
            $sub = Subscription::findOrFail($in['sub']);
            $this->assertSame(1, Payment::count());
            $this->assertTrue($sub->cancel_at_period_end);
            $this->assertTrue($sub->ends_at->equalTo($sub->paid_through));
            $this->assertSame('2026-12-01', $sub->paid_through->toDateString());
        });
    }

    public function test_checkouts_on_both_sides_of_expiry_keep_one_snapshot_without_free_coverage(): void
    {
        $this->isolated(function () {
            $in = $this->manual();
            $before = Subscription::findOrFail($in['sub'])->getAttributes();
            $after = array_replace($in, ['now' => '2026-11-01T06:00:01Z']);
            $this->race([$in + ['action' => 'checkout'], $after + ['action' => 'checkout']]);
            $this->assertSame(1, BillingOperation::count());
            $this->assertSame(0, Payment::count());
            $this->assertSame($before, Subscription::findOrFail($in['sub'])->getAttributes());
            $this->assertSame(10000, BillingOperation::sole()->request_data['amount_cents']);
        });
    }

    public function test_contradictory_verified_webhooks_cannot_erase_approved_money(): void
    {
        $this->isolated(function () {
            $this->billingFixture();
            $a = $this->billingEvent();
            $b = $this->billingEvent();
            $a->update(['available_at' => '2026-10-02 12:00:00']);
            $b->update(['available_at' => '2026-10-02 12:00:00']);
            $in = ['org' => $this->organization->id, 'now' => '2026-10-02T12:00:00Z', 'action' => 'event', 'remoteSubscription' => $this->remoteSubscription, 'invoice' => $this->invoice, 'remotePayment' => $this->remotePayment];
            $bad = array_replace($in, ['remotePayment' => array_replace($this->remotePayment, ['status' => 'rejected', 'date_last_updated' => '2026-10-01T11:00:00Z'])]);
            $this->race([$in + ['event' => $a->id], $bad + ['event' => $b->id]]);
            $this->assertSame(1, Payment::count());
            $this->assertSame('approved', Payment::sole()->provider_status);
            $this->assertSame(1, Charge::count());
            $this->assertSame('2026-11-01', Subscription::sole()->paid_through->toDateString());
        });
    }

    public function test_ambiguous_retry_racing_verified_recovery_never_reposts_to_provider(): void
    {
        $this->isolated(function () {
            $this->billingFixture();
            $this->operation->update(['status' => 'uncertain', 'provider_resource_id' => null, 'completed_at' => null]);
            $in = ['org' => $this->organization->id, 'now' => '2026-10-02T12:00:00Z', 'operation' => $this->operation->id, 'version' => $this->version->id, 'key' => $this->operation->idempotency_key, 'remoteSubscription' => $this->remoteSubscription, 'invoice' => $this->invoice, 'remotePayment' => $this->remotePayment];
            $results = $this->race([$in + ['action' => 'retry'], $in + ['action' => 'recover']]);
            $this->assertSame(0, array_sum(array_column($results, 'posts')));
            $this->assertSame(1, BillingOperation::count());
            $this->assertSame('completed', $this->operation->fresh()->status);
            $this->assertSame(0, Payment::count());
            $this->assertSame(0, Subscription::count());
        });
    }
}
