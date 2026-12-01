<?php

require __DIR__.'/test-bootstrap.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$input = json_decode(stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR);
if (! preg_match('/\Abilling_test_[a-f0-9]{12}\z/', $input['connection']['search_path'] ?? '')) {
    exit(2);
}
config(['database.default' => 'pgsql', 'database.connections.pgsql' => $input['connection']]);
\Tests\Support\TestDatabaseSafety::install($app);
\Illuminate\Support\Facades\DB::purge('pgsql');
try {
    $selected = ($input['evaluation'] ?? false) ? app(\App\Services\FreeTrial::class)->changeOffer(
        \App\Models\Organization::findOrFail($input['organization_id']), $input['plan_id'], 1, 'Cambio concurrente de evaluación'
    ) : app(\App\Services\FreeTrial::class)->select(
        \App\Models\Organization::findOrFail($input['organization_id']),
        $input['plan_id'], $input['previous_id'], 'Cambio concurrente ficticio'
    );
    echo json_encode(['result' => 'selected', 'id' => $selected->id]);
} catch (\Illuminate\Validation\ValidationException $error) {
    echo json_encode(['result' => 'stale']);
}
