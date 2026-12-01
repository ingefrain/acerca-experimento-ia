<?php

use App\Models\Charge;
use App\Models\Organization;
use App\Services\ChargeWaiverService;
use App\Services\ManualPaymentApplicationService;
use App\Services\ManualSubscriptionReactivationService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\Support\TestDatabaseSafety;

require __DIR__.'/test-bootstrap.php';
$input = json_decode(stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR);
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
config(['database.default' => 'pgsql', 'database.connections.pgsql' => $input['connection']]);
TestDatabaseSafety::install($app);
DB::statement("SET lock_timeout = '20s'");
DB::select("select set_config('application_name', ?, false)", [$input['name']]);
try {
    $charge = Charge::find($input['charge']);
    switch ($input['action']) {
        case 'pay': app(ManualPaymentApplicationService::class)->registerAndApply($charge, ['amount' => '100.00', 'paid_at' => now()->toIso8601String(), 'payment_method' => 'cash', 'concept' => 'LAB concurrent', 'idempotency_key' => $input['key']], $input['user']);
            break;
        case 'waive': app(ChargeWaiverService::class)->waive($charge, ['amount' => '100.00', 'reason' => 'LAB concurrent', 'grants_coverage' => false, 'idempotency_key' => $input['key']], $input['user']);
            break;
        case 'reactivate': app(ManualSubscriptionReactivationService::class)->reactivate(Organization::findOrFail($input['organization']), $input['user'], 'LAB concurrent');
            break;
        case 'cancel': app(\App\Services\BillingService::class)->cancelCharge($charge);
            break;
    }
    echo json_encode(['outcome' => 'applied']);
} catch (ValidationException $e) {
    echo json_encode(['outcome' => 'rejected', 'errors' => $e->errors()]);
}
