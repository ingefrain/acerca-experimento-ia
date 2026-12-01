<?php

use App\Models\Charge;
use App\Models\ChargeAdjustment;
use App\Models\Payment;
use App\Services\ChargeWaiverService;
use App\Services\ManualPaymentApplicationService;
use Illuminate\Contracts\Console\Kernel;
use Tests\Support\TestDatabaseSafety;

require __DIR__.'/test-bootstrap.php';
$input = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
config(['database.default' => 'pgsql', 'database.connections.pgsql' => $input['connection']]);
TestDatabaseSafety::install($app);
if (getenv('ACERCA_BILLING_LAB') !== '1') {
    throw new RuntimeException('Laboratory only.');
}
$pause = function () {
    echo 'INSERTED_UNCOMMITTED:'.getmypid()."\n";
    flush();
    sleep(20); // Parent terminates only this owned worker after observing the checkpoint.
    throw new RuntimeException('Parent did not terminate interruption worker.');
};
$charge = Charge::findOrFail($input['charge']);
if ($input['kind'] === 'payment') {
    Payment::created($pause);
    app(ManualPaymentApplicationService::class)->registerAndApply($charge, $input['data'], $input['user']);
} else {
    ChargeAdjustment::created($pause);
    app(ChargeWaiverService::class)->waive($charge, $input['data'], $input['user']);
}
