<?php

use App\Models\Charge;
use App\Models\Organization;
use App\Services\FreeTrial;
use App\Services\ManualPaymentApplicationService;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\Support\TestDatabaseSafety;

require __DIR__.'/test-bootstrap.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$input = json_decode(stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR);
config(['database.default' => 'pgsql', 'database.connections.pgsql' => $input['connection']]);
TestDatabaseSafety::install($app);
DB::purge('pgsql');
CarbonImmutable::setTestNow(CarbonImmutable::parse($input['now']));
Carbon\Carbon::setTestNow(CarbonImmutable::parse($input['now']));
try {
    $organization = Organization::findOrFail($input['organization_id']);
    $result = match ($input['action']) {
        'start' => \Tests\Fixtures\HistoricalTrialFixture::start($organization),
        'select' => app(FreeTrial::class)->select($organization, $input['plan_id']),
        'pay' => app(ManualPaymentApplicationService::class)->registerProviderAndApply(
            Charge::findOrFail($input['charge_id']), $input['payment']),
    };
    echo json_encode(['result' => 'ok']);
} catch (ValidationException $exception) {
    echo json_encode(['result' => 'rejected', 'errors' => array_keys($exception->errors())]);
}
