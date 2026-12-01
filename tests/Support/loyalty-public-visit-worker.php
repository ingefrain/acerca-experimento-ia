<?php
require dirname(__DIR__, 2).'/vendor/autoload.php';
$input = json_decode(stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR);
Tests\Support\LoyaltyRequestPostgresEnvironment::boot($input['schema'], $input['name']);
Carbon\Carbon::setTestNow($input['now']);
app('url')->forceRootUrl('http://localhost');
try {
    if ($input['action'] === 'create') {
        app(App\Services\LoyaltyPublicVisitRequests::class)->create($input['portal'], $input['token'], $input['key']);
    } else {
        $s=app(App\Services\LoyaltyVisitRequests::class);
        $s->{$input['action']}($input['org'],$input['request'],App\Models\User::findOrFail($input['actor']));
    }
    echo json_encode(['result'=>'ok']);
} catch (Illuminate\Validation\ValidationException|Symfony\Component\HttpKernel\Exception\HttpException $error) {
    echo json_encode(['result'=>'denied']);
}
