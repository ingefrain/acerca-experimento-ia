<?php

namespace Tests\BillingPostgres;

use App\Models\BillingEvent;
use App\Models\Charge;
use App\Models\CommercialSolution;
use App\Models\Organization;
use App\Models\Payment;
use App\Models\Subscription;
use App\Models\SubscriptionSolution;
use App\Services\CommercialTerms;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\Support\MercadoPagoFixtures;
use Tests\TestCase;

class BillingConcurrencyTest extends TestCase
{
    use MercadoPagoFixtures;

    public function test_concurrent_events_create_one_payment_invoice_and_renewal_with_real_postgres_constraints(): void
    {
        $this->assertSame('pgsql', DB::getDriverName());
        $schema = 'billing_test_'.bin2hex(random_bytes(6));
        $original = config('database.connections.pgsql');
        $workers = [];
        DB::statement('CREATE SCHEMA "'.$schema.'"');
        try {
            config(['database.connections.pgsql.search_path' => $schema]);
            DB::purge('pgsql');
            $this->assertSame($schema, DB::selectOne('SELECT current_schema() AS name')->name);
            $this->assertSame(0, Artisan::call('migrate', ['--database' => 'pgsql', '--force' => true]));
            $this->billingFixture();
            $solution = CommercialSolution::create(['name' => 'Agenda contratada', 'slug' => 'appointments', 'commercial_layer' => 'conversion']);
            $this->plan->solutions()->create(['commercial_solution_id' => $solution->id, 'limits' => ['staff_count' => 3]]);
            $snapshot = DB::transaction(fn () => app(CommercialTerms::class)->freeze($this->plan));
            $this->operation->update(['request_data' => ['previous_subscription_id' => null, 'commercial_snapshot' => $snapshot]]);
            $this->plan->solutions()->update(['limits' => json_encode(['staff_count' => 20])]);
            $events = [$this->billingEvent(), $this->billingEvent('subscription_authorized_payment', 'invoice123')];
            if (getenv('ACERCA_BILLING_LAB') === '1') {
                for ($i = 2; $i < 20; $i++) {
                    $events[] = $this->billingEvent();
                }
            }
            $width = count($events);
            DB::beginTransaction();
            Organization::whereKey($this->organization->id)->lockForUpdate()->firstOrFail();
            $names = [];
            foreach ($events as $number => $event) {
                $names[] = $name = $schema.'_worker_'.$number;
                $connection = config('database.connections.pgsql');
                $connection['application_name'] = $name;
                $worker = new Process([PHP_BINARY, base_path('tests/Support/billing-event-worker.php')], base_path(), ['APP_ENV' => 'testing']);
                // Connection secrets are passed in stdin, never command arguments or files.
                $worker->setInput(json_encode(['connection' => $connection, 'organization_id' => $this->organization->id,
                    'event_id' => $event->id, 'subscription' => $this->remoteSubscription, 'invoice' => $this->invoice, 'payment' => $this->remotePayment], JSON_THROW_ON_ERROR));
                $worker->setTimeout(45)->start();
                $workers[] = $worker;
            }
            $waiting = 0;
            $deadline = microtime(true) + 15;
            while ($waiting < $width && microtime(true) < $deadline) {
                DB::select('SELECT pg_stat_clear_snapshot()');
                $waiting = DB::table('pg_stat_activity')->whereIn('application_name', $names)->where('wait_event_type', 'Lock')->count();
                if ($waiting < $width) {
                    usleep(50000);
                }
            }
            $this->assertSame($width, $waiting, 'All workers must contend on the same organization row.');
            DB::commit();
            foreach ($workers as $worker) {
                $this->assertSame(0, $worker->wait(), 'Billing worker failed.');
                $result = json_decode($worker->getOutput(), true, 512, JSON_THROW_ON_ERROR);
                $this->assertSame('processed', $result['result'], $result['error'] ?? '');
            }
            $this->assertSame($width, BillingEvent::where('status', 'processed')->count());
            $this->assertSame(1, Payment::count());
            $this->assertSame(1, Charge::count());
            $this->assertSame(1, Subscription::count());
            $this->assertSame(1, SubscriptionSolution::count());
            $this->assertSame(3, Subscription::sole()->solutions()->sole()->limits->staff_count);
            $this->assertSame('Agenda contratada', Subscription::sole()->solutions()->sole()->solution_name_snapshot);
            $this->assertSame('2026-11-01', Subscription::firstOrFail()->paid_through->toDateString());
            $payment = Payment::firstOrFail();
            $duplicate = $payment->replicate()->fill(['idempotency_key' => (string) Str::uuid()]);
            $this->uniqueViolation(fn () => $duplicate->save(), 'payments_remote_unique');
            $charge = Charge::firstOrFail();
            $this->uniqueViolation(fn () => $charge->replicate()->save(), 'charges_remote_unique');
            $this->uniqueViolation(fn () => $charge->replicate()->fill(['provider_invoice_id' => 'otherinvoice'])->save(), 'charges_subscription_period_unique');
            $payment->update(['provider_account_id' => null]);
            $this->uniqueViolation(fn () => $payment->replicate()->fill(['idempotency_key' => (string) Str::uuid()])->save(), 'payments_remote_unique');
            $this->uniqueViolation(fn () => $payment->replicate()->fill(['provider_account_id' => '', 'idempotency_key' => (string) Str::uuid()])->save(), 'payments_remote_unique');
            // Same external ID is allowed in another environment/account, not within one scope.
            $payment->replicate()->fill(['provider_environment' => 'production', 'idempotency_key' => (string) Str::uuid()])->save();
            $payment->replicate()->fill(['provider_account_id' => 'another-account', 'idempotency_key' => (string) Str::uuid()])->save();
            $this->assertSame(3, Payment::count());
            $this->assertSame(0, Artisan::call('migrate:rollback', ['--database' => 'pgsql', '--step' => 1, '--force' => true]));
            $this->assertSame(1, Subscription::count());
            $this->assertSame(3, Payment::count());
            $this->assertSame(0, Artisan::call('migrate', ['--database' => 'pgsql', '--force' => true]));
        } finally {
            while (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
            foreach ($workers as $worker) {
                if ($worker->isRunning()) {
                    $worker->stop();
                }
            }
            if (getenv('ACERCA_BILLING_LAB') !== '1' && preg_match('/\Abilling_test_[a-f0-9]{12}\z/', $schema)) {
                DB::statement('DROP SCHEMA "'.$schema.'" CASCADE');
            }
            config(['database.connections.pgsql' => $original]);
            DB::purge('pgsql');
        }
    }

    private function uniqueViolation(callable $callback, string $index): void
    {
        try {
            DB::transaction($callback);
            $this->fail('Database must enforce '.$index);
        } catch (UniqueConstraintViolationException $error) {
            $this->assertStringContainsString($index, $error->getMessage());
        }
    }
}
