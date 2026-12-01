<?php

use App\Services\MicrositeImageService;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

// Separate PHP process used only by the PostgreSQL integration test.
require __DIR__.'/test-bootstrap.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$input = json_decode(stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR);
config(['database.default' => 'pgsql', 'database.connections.pgsql' => $input['connection']]);
\Tests\Support\TestDatabaseSafety::install($app);
DB::purge('pgsql');
CarbonImmutable::setTestNow(CarbonImmutable::parse($input['now']));
Carbon\Carbon::setTestNow(CarbonImmutable::parse($input['now']));
try {
    $page = new \App\Models\Microsite($input['page']);
    app(MicrositeImageService::class)->update($page, $input['page'], \Illuminate\Http\Request::create('/', 'POST'));
    echo json_encode(['result' => 'created', 'id' => $page->id]);
} catch (ValidationException $exception) {
    echo json_encode(['result' => 'rejected', 'errors' => array_keys($exception->errors())]);
}
