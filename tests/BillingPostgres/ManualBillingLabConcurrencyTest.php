<?php

namespace Tests\BillingPostgres;

use App\Models\Charge;
use App\Models\ChargeAdjustment;
use App\Models\Organization;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\SubscriptionStateChange;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class ManualBillingLabConcurrencyTest extends TestCase
{
    public function test_real_concurrent_manual_operations_preserve_balance_and_single_coverage(): void
    {
        $this->assertSame('1', getenv('ACERCA_BILLING_LAB'));
        $this->assertSame(0, Artisan::call('migrate', ['--force' => true]));
        $user = User::factory()->superAdmin()->create();
        $cases = [];
        foreach ([5, 10, 20] as $width) {
            foreach (['pay', 'waive', 'mixed', 'reactivate'] as $kind) {
                $cases[] = array_map(fn ($i) => $kind === 'mixed' ? ($i % 2 ? 'pay' : 'waive') : $kind, range(0, $width - 1));
            }
            $cases[] = array_merge(['cancel'], array_fill(0, $width - 1, 'pay'));
        }
        foreach ($cases as $actions) {
            $slug = 'lab-'.Str::uuid();
            $org = Organization::create(['name' => $slug, 'slug' => $slug, 'is_active' => true]);
            $plan = Plan::create(['name' => $slug, 'slug' => $slug, 'price' => 100, 'currency' => 'MXN', 'billing_interval' => 'monthly', 'is_active' => true]);
            $sub = $org->subscriptions()->create(['plan_id' => $plan->id, 'status' => 'expired', 'is_current' => true, 'billing_mode' => 'manual', 'starts_at' => now()->subMonths(3), 'paid_through' => now()->subMonth(), 'renews_at' => now()->subMonth(), 'grace_ends_at' => now()->subDays(20), 'amount' => 100, 'currency' => 'MXN', 'billing_interval' => 'monthly']);
            $charge = $actions[0] === 'reactivate' ? null : Charge::create(['organization_id' => $org->id, 'subscription_id' => $sub->id, 'created_by' => $user->id, 'kind' => 'subscription', 'amount' => 100, 'currency' => 'MXN', 'due_date' => now()->toDateString(), 'status' => 'pending', 'concept' => 'LAB concurrency']);
            $workers = [];
            $names = [];
            DB::beginTransaction();
            Organization::whereKey($org->id)->lockForUpdate()->firstOrFail();
            try {
                foreach ($actions as $i => $action) {
                    $name = 'lab_'.$org->id.'_'.$i;
                    $names[] = $name;
                    $w = new Process([PHP_BINARY, base_path('tests/Support/manual-billing-lab-worker.php')], base_path(), ['APP_ENV' => 'testing', 'ACERCA_BILLING_LAB' => '1']);
                    $w->setInput(json_encode(['connection' => config('database.connections.pgsql'), 'name' => $name, 'action' => $action, 'key' => (string) Str::uuid(), 'charge' => $charge?->id, 'organization' => $org->id, 'user' => $user->id]));
                    $w->setTimeout(45)->start();
                    $workers[] = $w;
                }
                $until = microtime(true) + 15;
                $waiting = 0;
                do {
                    DB::select('select pg_stat_clear_snapshot()');
                    $waiting = DB::table('pg_stat_activity')->whereIn('application_name', $names)->where('wait_event_type', 'Lock')->count();
                    if ($waiting === count($actions)) {
                        break;
                    }usleep(20000);
                } while (microtime(true) < $until);
                $this->assertSame(count($actions), $waiting, 'Every independent worker must wait on the organization lock');
                DB::commit();
                $results = [];
                foreach ($workers as $w) {
                    $this->assertSame(0, $w->wait(), $w->getErrorOutput());
                    $results[] = json_decode($w->getOutput(), true, 512, JSON_THROW_ON_ERROR);
                }
                $this->assertSame(1, count(array_filter($results, fn ($r) => $r['outcome'] === 'applied')));
                if ($charge) {
                    $this->assertSame(0, $charge->fresh()->balanceCents());
                    $cancelled = $charge->fresh()->status === 'cancelled';
                    $this->assertSame($cancelled ? 0 : 1, Payment::where('charge_id', $charge->id)->count() + ChargeAdjustment::where('charge_id', $charge->id)->count());
                    if ($cancelled) {
                        $this->assertSame('expired', $sub->fresh()->status);
                        $this->assertNull($charge->fresh()->period_start);
                    }
                } else {
                    $this->assertSame(1, SubscriptionStateChange::where('subscription_id', $sub->id)->count());
                    $this->assertSame('active', $sub->fresh()->status);
                }
                fwrite(STDOUT, json_encode(['organization' => $org->id, 'subscription' => $sub->id, 'actions' => $actions, 'waiting' => $waiting, 'results' => $results]).PHP_EOL);
            } finally {
                while (DB::transactionLevel()) {
                    DB::rollBack();
                }foreach ($workers as $w) {
                    if ($w->isRunning()) {
                        $w->stop();
                    }
                }
            }
        }
    }
}
