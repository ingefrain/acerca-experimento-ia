<?php

namespace Tests\BillingPostgres;

use App\Models\Charge;
use App\Models\ChargeAdjustment;
use App\Models\Organization;
use App\Models\Payment;
use App\Models\User;
use App\Services\ChargeWaiverService;
use App\Services\ManualPaymentApplicationService;
use App\Services\Money;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class BillingAdversarialVolumeTest extends TestCase
{
    public function test_seeded_sequences_and_volume_preserve_the_ledger_after_every_operation(): void
    {
        $this->assertSame('1', getenv('ACERCA_BILLING_LAB'));
        $this->assertSame('acerca_billing_lab', DB::selectOne('select current_database() db')->db);
        $this->assertSame(0, Artisan::call('migrate', ['--force' => true]));
        $seed = 20261108;
        mt_srand($seed);
        $started = microtime(true);
        $user = User::factory()->superAdmin()->create();
        $ops = 0;
        $cash = 0;
        $waived = 0;
        $ids = [];
        for ($o = 0; $o < 100; $o++) {
            if ($o % 10 === 0) {
                fwrite(STDOUT, json_encode(['progress_organizations' => $o, 'elapsed' => microtime(true) - $started]).PHP_EOL);
            }
            $org = Organization::create(['name' => 'LAB adversarial '.$o, 'slug' => 'lab-adversarial-'.$o, 'is_active' => true]);
            $ids[] = $org->id;
            for ($c = 0; $c < 10; $c++) {
                $charge = Charge::create(['organization_id' => $org->id, 'created_by' => $user->id, 'kind' => 'manual', 'amount' => '100.00', 'currency' => 'MXN', 'status' => 'pending', 'due_date' => '2026-11-08', 'concept' => 'LAB seed '.$seed.' charge '.$c]);
                $remaining = 10000;
                foreach (['pay', 'waive', 'pay'] as $i => $action) {
                    $cents = $i === 2 ? $remaining : mt_rand(1, $remaining - ($i === 0 ? 2 : 1));
                    $data = ['amount' => number_format($cents / 100, 2, '.', ''), 'idempotency_key' => (string) Str::uuid()];
                    if ($action === 'pay') {
                        $data += ['paid_at' => '2026-11-08T00:00:00-06:00', 'payment_method' => 'cash', 'concept' => 'LAB seeded'];
                        $svc = app(ManualPaymentApplicationService::class);
                        $a = $svc->registerAndApply($charge, $data, $user->id);
                        $svc->registerAndApply($charge, $data, $user->id);
                        $cash += $cents;
                    } else {
                        $data += ['reason' => 'LAB seeded waiver', 'grants_coverage' => false];
                        $svc = app(ChargeWaiverService::class);
                        $a = $svc->waive($charge, $data, $user->id);
                        $b = $svc->waive($charge, $data, $user->id);
                        $this->assertSame($a->id, $b->id);
                        $waived += $cents;
                    }
                    $ops += 2;
                    $remaining -= $cents;
                    $this->assertSame($remaining, $charge->fresh()->balanceCents(), 'seed '.$seed.' org '.$o.' charge '.$c.' op '.$i);
                    $this->assertSame(10000, Money::cents($charge->fresh()->payments()->sum('amount')) + Money::cents($charge->adjustments()->sum('amount')) + $remaining);
                }
                $this->assertSame(2, $charge->payments()->count());
                $this->assertSame(1, $charge->adjustments()->count());
                $this->assertSame('paid', $charge->fresh()->status);
            }
        }
        $this->assertSame(2000, Payment::whereIn('organization_id', $ids)->count());
        $this->assertSame(1000, ChargeAdjustment::whereIn('organization_id', $ids)->count());
        $this->assertSame($cash, Money::cents(Payment::whereIn('organization_id', $ids)->sum('amount')));
        $this->assertSame($waived, Money::cents(ChargeAdjustment::whereIn('organization_id', $ids)->sum('amount')));
        $reconcile = DB::selectOne('select count(*) n from charges c where c.amount-coalesce((select sum(amount) from payments p where p.charge_id=c.id),0)-coalesce((select sum(amount) from charge_adjustments a where a.charge_id=c.id),0)<0');
        $this->assertSame(0, (int) $reconcile->n);
        fwrite(STDOUT, json_encode(['seed' => $seed, 'organizations' => 100, 'charges' => 1000, 'operations_including_replays' => $ops, 'cash_cents' => $cash, 'waived_cents' => $waived, 'elapsed_seconds' => round(microtime(true) - $started, 3)]).PHP_EOL);
    }

    public function test_invalid_amounts_cancelled_charge_and_last_cent_fail_closed(): void
    {
        $user = User::factory()->superAdmin()->create();
        $org = Organization::create(['name' => 'LAB boundaries', 'slug' => 'lab-boundaries', 'is_active' => true]);
        $charge = Charge::create(['organization_id' => $org->id, 'kind' => 'manual', 'amount' => '0.01', 'currency' => 'MXN', 'status' => 'pending', 'due_date' => '2026-11-08', 'concept' => 'LAB cent']);
        foreach (['0.00', '-0.01', '0.02', '999999999999.99'] as $amount) {
            try {
                app(ManualPaymentApplicationService::class)->registerAndApply($charge, ['amount' => $amount, 'paid_at' => '2026-11-08', 'payment_method' => 'cash', 'concept' => 'LAB invalid', 'idempotency_key' => (string) Str::uuid()], $user->id);
                $this->fail('Invalid amount accepted: '.$amount);
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('amount', $e->errors());
            }
        }
        $this->assertSame(0, $charge->payments()->count());
        $charge->update(['status' => 'cancelled']);
        try {
            app(ChargeWaiverService::class)->waive($charge, ['amount' => '0.01', 'reason' => 'LAB cancelled', 'grants_coverage' => false, 'idempotency_key' => (string) Str::uuid()], $user->id);
            $this->fail('Cancelled charge adjusted');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('amount',$e->errors());
        }
        $this->assertSame(0,$charge->adjustments()->count());
    }
}
