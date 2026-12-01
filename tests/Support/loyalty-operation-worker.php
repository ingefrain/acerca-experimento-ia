<?php

use App\Models\Organization;
use App\Services\LoyaltyCommercial;
use App\Services\LoyaltyOperations;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

require __DIR__.'/test-bootstrap.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$input = json_decode(stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR);
config(['database.default' => 'pgsql', 'database.connections.pgsql' => $input['connection']]);
\Tests\Support\TestDatabaseSafety::install($app);
DB::purge('pgsql');
try {
    $operations = app(LoyaltyOperations::class);
    $result = match ($input['operation']) {
        'register' => app(LoyaltyCommercial::class)->register(Organization::findOrFail($input['organization_id']), 'Consumidor ficticio concurrente', $input['key']),
        'visit' => $operations->visit($input['organization_id'], $input['customer_id'], $input['user_id'], $input['key'], $input['confirmed_visit_id'] ?? null),
        'void' => $operations->void($input['organization_id'], $input['customer_id'], $input['visit_id'], $input['user_id'], 'Corrección concurrente ficticia'),
        'redeem' => $operations->redeem($input['organization_id'], $input['customer_id'], $input['reward_id'], $input['user_id'], $input['key']),
    };
    echo json_encode(['result' => 'ok', 'id' => $result->id]);
} catch (ValidationException $error) {
    echo json_encode(['result' => 'rejected', 'errors' => array_keys($error->errors())]);
}
