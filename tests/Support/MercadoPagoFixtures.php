<?php

namespace Tests\Support;

use App\Billing\BillingEventInbox;
use App\Billing\MercadoPagoEventProcessor;
use App\Billing\ProviderScope;
use App\Models\BillingEvent;
use App\Models\BillingOperation;
use App\Models\BillingPlanVersion;
use App\Models\Organization;
use App\Models\Plan;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

trait MercadoPagoFixtures
{
    protected Organization $organization;

    protected Plan $plan;

    protected BillingPlanVersion $version;

    protected BillingOperation $operation;

    protected array $remoteSubscription;

    protected array $invoice;

    protected array $remotePayment;

    protected function billingFixture(): void
    {
        config(['mercadopago.enabled' => true, 'mercadopago.checkout_enabled' => true, 'mercadopago.environment' => 'sandbox', 'mercadopago.account_id' => '1001',
            'mercadopago.site_id' => 'MLM',
            'mercadopago.access_token' => 'TEST-fake-not-a-credential', 'mercadopago.public_key' => 'TEST-public-key-for-browser',
            'mercadopago.webhook_secret' => 'test-signature-secret',
            'mercadopago.credential_type' => 'test',
            'mercadopago.back_url' => 'https://example.test/admin', 'mercadopago.queue_connection' => 'billing_database']);
        $this->organization = Organization::create(['name' => 'Billing demo', 'slug' => 'billing-demo']);
        config(['mercadopago.sandbox_organization_ids' => [$this->organization->id]]);
        $this->plan = Plan::create(['name' => 'Pro', 'slug' => 'pro-mp', 'billing_interval' => 'monthly', 'price' => '499.00', 'currency' => 'MXN']);
        $scope = app(ProviderScope::class)->attributes();
        $this->version = BillingPlanVersion::create($scope + ['plan_id' => $this->plan->id, 'provider_plan_id' => 'plan123',
            'version' => 1, 'amount' => '499.00', 'currency' => 'MXN', 'billing_interval' => 'monthly', 'is_active' => true]);
        $this->operation = BillingOperation::create($scope + ['id' => (string) Str::uuid(), 'organization_id' => $this->organization->id,
            'billing_plan_version_id' => $this->version->id, 'kind' => 'create_subscription', 'idempotency_key' => (string) Str::uuid(),
            'provider_resource_id' => 'sub123', 'request_data' => ['previous_subscription_id' => null], 'status' => 'completed', 'completed_at' => now()]);
        $this->remoteSubscription = ['id' => 'sub123', 'collector_id' => 1001, 'preapproval_plan_id' => 'plan123', 'external_reference' => $this->operation->id,
            'status' => 'authorized', 'last_modified' => '2026-10-01T12:00:00Z', 'next_payment_date' => '2026-11-01T00:00:00Z',
            'auto_recurring' => ['frequency' => 1, 'frequency_type' => 'months', 'transaction_amount' => 499, 'currency_id' => 'MXN']];
        $this->invoice = ['id' => 'invoice123', 'preapproval_id' => 'sub123', 'external_reference' => $this->operation->id,
            'currency_id' => 'MXN', 'transaction_amount' => 499, 'debit_date' => '2026-10-01T00:00:00Z',
            'last_modified' => '2026-10-01T12:00:00Z', 'status' => 'processed', 'payment' => ['id' => 12345, 'status' => 'approved']];
        $this->remotePayment = ['id' => 12345, 'collector_id' => 1001, 'live_mode' => false, 'currency_id' => 'MXN',
            'transaction_amount' => 499, 'status' => 'approved', 'date_approved' => '2026-10-01T12:00:00Z',
            'date_last_updated' => '2026-10-01T12:00:00Z', 'external_reference' => $this->operation->id];
        $this->fakeBillingHttp();
    }

    protected function fakeBillingHttp(): void
    {
        Http::preventStrayRequests();
        $baseline = DB::transactionLevel();
        Http::fake(function (Request $request) use ($baseline) {
            $this->assertSame($baseline, DB::transactionLevel(), 'No provider HTTP inside a business transaction.');
            $path = parse_url($request->url(), PHP_URL_PATH);
            if ($path === '/users/me') {
                return Http::response(['id' => 1001, 'tags' => ['test_user']]);
            }
            if ($path === '/preapproval_plan' && $request->method() === 'POST') {
                return Http::response(['id' => 'plan-new-'.Str::random(8), 'collector_id' => 1001, 'reason' => $request['reason'], 'auto_recurring' => $request['auto_recurring']]);
            }
            if ($path === '/preapproval_plan/plan123') {
                return Http::response(['id' => 'plan123', 'collector_id' => 1001, 'auto_recurring' => $this->remoteSubscription['auto_recurring']]);
            }
            if ($path === '/preapproval' && $request->method() === 'POST') {
                return Http::response(array_replace($this->remoteSubscription, ['external_reference' => $request['external_reference']]));
            }
            if ($path === '/preapproval/sub123') {
                return Http::response($request->method() === 'PUT' ? array_replace($this->remoteSubscription, ['status' => $request['status']]) : $this->remoteSubscription);
            }
            if ($path === '/authorized_payments/search') {
                return Http::response(['results' => [$this->invoice]]);
            }
            if ($path === '/authorized_payments/'.$this->invoice['id']) {
                return Http::response($this->invoice);
            }
            if ($path === '/v1/payments/'.$this->remotePayment['id']) {
                return Http::response($this->remotePayment);
            }

            return Http::response(['error' => 'unexpected_test_request'], 404);
        });
    }

    protected function billingEvent(string $topic = 'payment', ?string $resource = null, ?string $identity = null): BillingEvent
    {
        return app(BillingEventInbox::class)->receive($topic, $resource ?? (string) $this->remotePayment['id'], $identity ?? (string) Str::uuid());
    }

    protected function processBillingEvent(?BillingEvent $event = null): BillingEvent
    {
        $event ??= $this->billingEvent();
        app(MercadoPagoEventProcessor::class)->process($event->id);

        return $event->refresh();
    }
}
