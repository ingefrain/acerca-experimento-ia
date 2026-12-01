<?php

use App\Models\User;
use App\Services\LoyaltyConsumerDevices;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\LoyaltyRequestPostgresEnvironment;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$input = json_decode(stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR);
LoyaltyRequestPostgresEnvironment::boot($input['schema'], $input['name']);
Carbon\Carbon::setTestNow($input['now']);
app('url')->forceRootUrl('http://localhost');
try {
    $s = app(LoyaltyConsumerDevices::class);
    if ($input['action'] === 'issue') {
        $s->issue($input['portal'], $input['secret'], $input['candidate']);
    } elseif ($input['action'] === 'renew') {
        $s->renew($input['portal'], $input['token'], $input['candidate']);
    } else {
        $s->revoke($input['org'], $input['customer'], $input['device'], User::findOrFail($input['actor']));
    }
    echo json_encode(['result' => 'ok']);
} catch (ValidationException|HttpException $e) {
    echo json_encode(['result' => 'denied']);
}
