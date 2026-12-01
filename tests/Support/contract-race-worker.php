<?php

use App\Billing\BillingFailure;
use App\Billing\BillingOperations;
use App\Billing\MercadoPagoEventProcessor;
use App\Models\BillingEvent;
use App\Models\BillingOperation;
use App\Models\BillingPlanVersion;
use App\Models\Charge;
use App\Models\Organization;
use App\Models\Subscription;
use App\Services\BillingService;
use App\Services\ManualPaymentApplicationService;
use App\Services\SubscriptionCancellationService;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Tests\Support\TestDatabaseSafety;

require __DIR__.'/test-bootstrap.php';
$in = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
config(['database.default' => 'pgsql', 'database.connections.pgsql' => $in['connection']]);
TestDatabaseSafety::install($app);
if (getenv('ACERCA_BILLING_LAB') !== '1') {
    throw new RuntimeException('Lab only');
}
DB::statement("SET lock_timeout='15s'");
DB::statement("SET statement_timeout='20s'");
DB::select("SELECT set_config('application_name', ?, false)", [$in['name']]);
Carbon::setTestNow($in['now']);
CarbonImmutable::setTestNow($in['now']);
config(['mercadopago.enabled' => true, 'mercadopago.checkout_enabled' => true, 'mercadopago.environment' => 'sandbox', 'mercadopago.credential_type' => 'test', 'mercadopago.account_id' => '1001', 'mercadopago.access_token' => 'TEST-fake', 'mercadopago.back_url' => 'https://example.test/admin', 'mercadopago.sandbox_organization_ids' => [$in['org']]]);
Http::preventStrayRequests();
$posts = 0;
Http::fake(function ($r) use ($in, &$posts) {
    if ($r->method() !== 'GET') {
        $posts++;
        throw new RuntimeException('Unexpected provider mutation');
    }

    return Http::response(match (parse_url($r->url(), PHP_URL_PATH)) {
        '/users/me' => ['id' => 1001, 'tags' => ['test_user']], '/preapproval/sub123' => $in['remoteSubscription'],
        '/authorized_payments/invoice123' => $in['invoice'], '/authorized_payments/search' => ['results' => [$in['invoice']]],
        '/v1/payments/12345' => $in['remotePayment'],default => throw new RuntimeException('Unexpected provider GET')
    });
});
DB::select('SELECT pg_advisory_lock_shared(?)', [$in['barrier']]);
DB::select('SELECT pg_advisory_unlock_shared(?)', [$in['barrier']]);
try {
    $org = Organization::findOrFail($in['org']);
    $charge = isset($in['charge']) ? Charge::findOrFail($in['charge']) : null;
    $result = match ($in['action']) {
        'pay' => app(ManualPaymentApplicationService::class)->registerAndApply($charge, ['amount' => '100.00', 'paid_at' => $in['now'], 'payment_method' => 'cash', 'concept' => 'LAB race', 'idempotency_key' => $in['key']], $in['actor']),
        'change' => app(BillingService::class)->subscribe($org, ['plan_id' => $in['plan'], 'status' => 'active', 'starts_at' => $in['now'], 'renews_at' => '2027-01-01']),
        'cancel' => app(SubscriptionCancellationService::class)->cancel(Subscription::findOrFail($in['sub'])),
        'checkout' => app(BillingOperations::class)->startCheckoutForCharge($charge),
        'event' => app(MercadoPagoEventProcessor::class)->process($in['event']),
        'retry' => app(BillingOperations::class)->start($org, BillingPlanVersion::findOrFail($in['version']), 'buyer@example.test', 'fake-token', $in['key']),
        'recover' => app(BillingOperations::class)->recover(BillingOperation::findOrFail($in['operation']), 'sub123')
    };
    echo json_encode(['outcome' => 'applied', 'posts' => $posts, 'status' => $result->status ?? null, 'event' => isset($in['event']) ? BillingEvent::find($in['event'])?->only(['status', 'last_error', 'attempts']) : null]);
} catch (ValidationException|BillingFailure $e) {
    echo json_encode(['outcome' => 'rejected', 'posts' => $posts, 'reason' => $e->getMessage()]);
}
