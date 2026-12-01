<?php

use App\Billing\MercadoPagoEventProcessor;
use App\Models\BillingEvent;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

require __DIR__.'/test-bootstrap.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$input = json_decode(stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR);
if (! preg_match('/\Abilling_test_[a-f0-9]{12}\z/', $input['connection']['search_path'] ?? '')) {
    exit(2);
}
config(['database.default' => 'pgsql', 'database.connections.pgsql' => $input['connection'],
    'mercadopago.enabled' => true, 'mercadopago.environment' => 'sandbox', 'mercadopago.account_id' => '1001',
    'mercadopago.credential_type' => 'test',
    'mercadopago.access_token' => 'TEST-fake-not-a-credential', 'mercadopago.credential_type' => 'test',
    'mercadopago.sandbox_organization_ids' => [$input['organization_id']]]);
\Tests\Support\TestDatabaseSafety::install($app);
DB::purge('pgsql');
DB::statement("SET lock_timeout = '20s'");
DB::statement("SET statement_timeout = '40s'");
Http::preventStrayRequests();
Http::fake(function ($request) use ($input) {
    if (DB::transactionLevel() !== 0) {
        throw new LogicException('http_under_transaction');
    }
    $path = parse_url($request->url(), PHP_URL_PATH);

    return Http::response(match ($path) {
        '/users/me' => ['id' => 1001, 'tags' => ['test_user']],
        '/preapproval/sub123' => $input['subscription'],
        '/authorized_payments/invoice123' => $input['invoice'],
        '/authorized_payments/search' => ['results' => [$input['invoice']]],
        '/v1/payments/12345' => $input['payment'],
        default => throw new LogicException('unexpected_http'),
    });
});
app(MercadoPagoEventProcessor::class)->process($input['event_id']);
$event = BillingEvent::findOrFail($input['event_id']);
echo json_encode(['result' => $event->status, 'error' => $event->last_error]);
