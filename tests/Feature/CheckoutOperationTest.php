<?php

namespace Tests\Feature;

use App\Billing\BillingFailure;
use App\Billing\BillingOperations;
use App\Billing\ProviderScope;
use App\Models\BillingOperation;
use App\Models\Charge;
use App\Models\Payment;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use LogicException;
use Tests\Concerns\CreatesSaas;
use Tests\TestCase;

class CheckoutOperationTest extends TestCase
{
    use CreatesSaas { setUp as private setUpSaas; }
    use RefreshDatabase;

    protected function setUp(): void
    {
        $this->setUpSaas();
        config([
            'mercadopago.enabled' => true,
            'mercadopago.checkout_enabled' => true,
            'mercadopago.environment' => 'sandbox',
            'mercadopago.credential_type' => 'test',
            'mercadopago.account_id' => '1001',
            'mercadopago.access_token' => 'TEST-local-checkout',
            'mercadopago.back_url' => 'https://example.test/admin/subscription',
            'mercadopago.sandbox_organization_ids' => [$this->a->id],
        ]);
        Http::preventStrayRequests();
    }

    public function test_pending_charge_creates_local_checkout_with_charge_and_economic_snapshot(): void
    {
        $charge = $this->charge('129.00', 'Mensualidad Menú Esencial');
        $subscriptionBefore = $this->a->currentSubscription()->firstOrFail()->attributesToArray();

        $operation = app(BillingOperations::class)->startCheckoutForCharge($charge);

        $this->assertSame(BillingOperation::KIND_CREATE_CHECKOUT, $operation->kind);
        $this->assertSame('pending', $operation->status);
        $this->assertSame($charge->id, $operation->charge_id);
        $this->assertTrue($operation->charge->is($charge));
        $this->assertTrue($charge->billingOperations()->sole()->is($operation));
        $this->assertSame([
            'charge_id' => $charge->id,
            'organization_id' => $this->a->id,
            'amount_cents' => 12900,
            'currency' => 'MXN',
            'concept' => 'Mensualidad Menú Esencial',
            'balance_snapshot_cents' => 12900,
            'external_reference' => $operation->id,
            'checkout_attempt' => 1,
            'return_url' => config('mercadopago.back_url'),
        ], $operation->request_data);
        $this->assertNull($operation->provider_resource_id);
        $this->assertDatabaseCount('payments', 0);
        $this->assertSame($subscriptionBefore, $this->a->currentSubscription()->firstOrFail()->attributesToArray());
        Http::assertNothingSent();
    }

    public function test_partial_payment_reduces_checkout_snapshot_to_current_balance(): void
    {
        $charge = $this->charge('500.00');
        $this->payment($charge, '200.00');
        $before = Payment::count();

        $operation = app(BillingOperations::class)->startCheckoutForCharge($charge);

        $this->assertSame(30000, $operation->request_data['amount_cents']);
        $this->assertSame(30000, $operation->request_data['balance_snapshot_cents']);
        $this->assertSame($before, Payment::count());
        Http::assertNothingSent();
    }

    public function test_paid_and_cancelled_charges_reject_checkout(): void
    {
        $paid = $this->charge('100.00');
        $this->payment($paid, '100.00');
        $cancelled = $this->charge('100.00');
        $cancelled->update(['status' => 'cancelled']);

        $this->expectBillingFailure('checkout_charge_paid', fn () => app(BillingOperations::class)->startCheckoutForCharge($paid));
        $this->expectBillingFailure('checkout_charge_cancelled', fn () => app(BillingOperations::class)->startCheckoutForCharge($cancelled));
        $this->assertDatabaseCount('billing_operations', 0);
        Http::assertNothingSent();
    }

    public function test_create_checkout_requires_charge_but_historical_operations_remain_valid(): void
    {
        $attributes = app(ProviderScope::class)->attributes();
        $historical = BillingOperation::create($attributes + [
            'id' => (string) Str::uuid(),
            'organization_id' => $this->a->id,
            'kind' => 'create_subscription',
            'idempotency_key' => hash('sha256', Str::random()),
            'request_data' => [],
        ]);
        $this->assertNull($historical->charge_id);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('create_checkout_requires_charge');
        BillingOperation::create($attributes + [
            'id' => (string) Str::uuid(),
            'organization_id' => $this->a->id,
            'kind' => BillingOperation::KIND_CREATE_CHECKOUT,
            'idempotency_key' => hash('sha256', Str::random()),
            'request_data' => [],
        ]);
    }

    public function test_active_checkout_is_reused_and_failed_checkout_allows_a_new_operation(): void
    {
        $charge = $this->charge();
        $operations = app(BillingOperations::class);
        $this->assertSame(['pending', 'processing', 'uncertain'], BillingOperation::ACTIVE_CHECKOUT_STATUSES);

        $first = $operations->startCheckoutForCharge($charge);
        $this->assertTrue($first->is($operations->startCheckoutForCharge($charge)));
        $this->assertDatabaseCount('billing_operations', 1);

        $first->update(['status' => 'failed']);
        $second = $operations->startCheckoutForCharge($charge);
        $this->assertFalse($first->is($second));
        $this->assertDatabaseCount('billing_operations', 2);
        $this->assertSame(1, BillingOperation::query()->activeCheckout()->where('charge_id', $charge->id)->count());
        Http::assertNothingSent();
    }

    public function test_database_prevents_two_active_checkouts_for_the_same_charge(): void
    {
        $charge = $this->charge();
        $first = app(BillingOperations::class)->startCheckoutForCharge($charge);

        try {
            DB::transaction(fn () => BillingOperation::create(app(ProviderScope::class)->attributes() + [
                'id' => (string) Str::uuid(),
                'organization_id' => $this->a->id,
                'charge_id' => $charge->id,
                'kind' => BillingOperation::KIND_CREATE_CHECKOUT,
                'status' => 'processing',
                'idempotency_key' => hash('sha256', Str::random()),
                'request_data' => $first->request_data,
            ]));
            $this->fail('The partial unique index must reject a second active checkout.');
        } catch (QueryException $error) {
            $this->assertContains($error->errorInfo[0] ?? $error->getCode(), ['23000', '23505']);
            $this->assertTrue(
                str_contains($error->getMessage(), 'billing_operations_active_checkout_unique')
                || str_contains($error->getMessage(), 'billing_operations.charge_id'),
                'The database must identify the active-checkout uniqueness rule.',
            );
        }

        $this->assertSame(1, BillingOperation::query()->activeCheckout()->where('charge_id', $charge->id)->count());
        Http::assertNothingSent();
    }

    private function charge(string $amount = '100.00', string $concept = 'Cargo de prueba'): Charge
    {
        return $this->a->charges()->create([
            'kind' => 'manual',
            'amount' => $amount,
            'currency' => 'MXN',
            'due_date' => now(config('acerca.timezone'))->toDateString(),
            'status' => 'pending',
            'concept' => $concept,
        ]);
    }

    private function payment(Charge $charge, string $amount): Payment
    {
        return $charge->payments()->create([
            'organization_id' => $charge->organization_id,
            'amount' => $amount,
            'currency' => $charge->currency,
            'paid_at' => now(),
            'payment_method' => 'transfer',
            'concept' => 'Pago previo',
            'idempotency_key' => (string) Str::uuid(),
        ]);
    }

    private function expectBillingFailure(string $message, callable $callback): void
    {
        try {
            $callback();
            $this->fail('Expected BillingFailure: '.$message);
        } catch (BillingFailure $error) {
            $this->assertSame($message, $error->getMessage());
        }
    }
}
