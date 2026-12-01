<?php

namespace Tests\BillingPostgres;

use App\Models\Charge;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\User;
use App\Services\ChargeWaiverService;
use App\Services\ManualPaymentApplicationService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class BillingInterruptionTest extends TestCase
{
    public function test_killed_workers_rollback_payment_and_adjustment_and_exact_retry_recovers(): void
    {
        $this->assertSame('1', getenv('ACERCA_BILLING_LAB'));
        $this->assertSame(0, Artisan::call('migrate', ['--force' => true]));
        $actor = User::factory()->superAdmin()->create();
        foreach (['payment', 'waiver'] as $kind) {
            $slug = 'interruption-'.Str::uuid();
            $org = Organization::create(['name' => $slug, 'slug' => $slug]);
            $plan = Plan::create(['name' => $slug, 'slug' => $slug, 'price' => 100, 'currency' => 'MXN', 'billing_interval' => 'monthly']);
            $sub = $org->subscriptions()->create(['plan_id' => $plan->id, 'status' => 'expired', 'starts_at' => now()->subMonths(3), 'paid_through' => now()->subMonth(), 'renews_at' => now()->subMonth(), 'grace_ends_at' => now()->subDays(20), 'amount' => 100, 'currency' => 'MXN', 'billing_interval' => 'monthly', 'is_current' => true, 'billing_mode' => 'manual']);
            $before = $sub->fresh()->attributesToArray();
            $charge = Charge::create(['organization_id' => $org->id, 'subscription_id' => $sub->id, 'created_by' => $actor->id, 'kind' => 'subscription', 'amount' => 100, 'currency' => 'MXN', 'status' => 'pending', 'due_date' => now()->toDateString(), 'concept' => 'LAB interruption']);
            $data = ['amount' => '100.00', 'idempotency_key' => (string) Str::uuid(), 'paid_at' => now()->toIso8601String(), 'payment_method' => 'cash', 'concept' => 'LAB interruption', 'reason' => 'LAB interruption', 'grants_coverage' => false];
            $worker = new Process([PHP_BINARY, base_path('tests/Support/billing-interruption-worker.php')], base_path(), ['APP_ENV' => 'testing', 'ACERCA_BILLING_LAB' => '1']);
            $worker->setInput(json_encode(['connection' => config('database.connections.pgsql'), 'charge' => $charge->id, 'user' => $actor->id, 'kind' => $kind, 'data' => $data], JSON_THROW_ON_ERROR));
            $worker->setTimeout(30)->start();
            try {
                $deadline = microtime(true) + 10;
                while ($worker->isRunning() && ! str_contains($worker->getOutput(), 'INSERTED_UNCOMMITTED') && microtime(true) < $deadline) {
                    usleep(20000);
                }
                $this->assertStringContainsString('INSERTED_UNCOMMITTED', $worker->getOutput(), $worker->getErrorOutput());
                $this->assertSame(0, $charge->payments()->count() + $charge->adjustments()->count(), 'Uncommitted writes must not be visible.');
                $this->assertSame(1, preg_match('/INSERTED_UNCOMMITTED:(\d+)/', $worker->getOutput(), $checkpoint));
                $terminationStarted = microtime(true);
                if (PHP_OS_FAMILY === 'Windows') {
                    // Symfony may own a cmd wrapper. Kill only the PHP PID reported
                    // by this freshly spawned fixture while it holds its checkpoint.
                    $terminate = new Process(['powershell', '-NoProfile', '-NonInteractive', '-Command',
                        'Stop-Process -Id '.((int) $checkpoint[1]).' -Force -ErrorAction Stop']);
                    $terminate->setTimeout(10)->mustRun();
                }
                $worker->stop(0);
                $this->assertLessThan(10, microtime(true) - $terminationStarted, 'Must interrupt before the worker fallback exception.');
                $this->assertStringNotContainsString('Parent did not terminate', $worker->getErrorOutput());
            } finally {
                if ($worker->isRunning()) {
                    $worker->stop(0);
                }
            }
            $this->assertSame(0, $charge->payments()->count() + $charge->adjustments()->count());
            $this->assertSame($before, $sub->fresh()->attributesToArray());
            $this->assertSame(10000, $charge->fresh()->balanceCents());
            for ($i = 0; $i < 2; $i++) {
                if ($kind === 'payment') {
                    app(ManualPaymentApplicationService::class)->registerAndApply($charge, $data, $actor->id);
                } else {
                    app(ChargeWaiverService::class)->waive($charge, $data, $actor->id);
                }
            }
            $this->assertSame(1, $charge->payments()->count() + $charge->adjustments()->count());
            $this->assertSame(0, $charge->fresh()->balanceCents());
            if ($kind === 'waiver') {
                $this->assertSame($before, $sub->fresh()->attributesToArray());
            } else {
                $this->assertSame('active', $sub->fresh()->status);
            }
        }
    }
}
