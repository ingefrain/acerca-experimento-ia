<?php

use App\Models\Organization;
use App\Models\User;
use App\Services\SupportRequests;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Tests\Support\TestDatabaseSafety;

require __DIR__.'/test-bootstrap.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$input = json_decode(stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR);
if (! preg_match('/\Abilling_test_[a-f0-9]{12}\z/', $input['connection']['search_path'] ?? '')) {
    exit(2);
}
config(['database.default' => 'pgsql', 'database.connections.pgsql' => $input['connection'],
    'notifications.email_enabled' => false, 'notifications.internal_enabled' => false, 'notifications.telegram.enabled' => false]);
TestDatabaseSafety::install($app);
DB::purge('pgsql');
$record = app(SupportRequests::class)->submit(
    Organization::findOrFail($input['organization_id']),
    User::findOrFail($input['user_id']), $input['payload'], $input['payload']['submission_token']
);
echo json_encode(['id' => $record->id, 'folio' => $record->folio]);
