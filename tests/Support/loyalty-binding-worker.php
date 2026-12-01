<?php

use App\Models\User;
use App\Services\LoyaltyBindings;
use Illuminate\Validation\ValidationException;
use Tests\Support\LoyaltyRequestPostgresEnvironment;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$input = json_decode(stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR);
LoyaltyRequestPostgresEnvironment::boot($input['schema'], $input['name']);
try {
    $service = app(LoyaltyBindings::class);
    $result = $input['action'] === 'redeem'
        ? $service->redeem($input['portal'], $input['secret'])
        : $service->resolve($input['org'], $input['binding'], User::findOrFail($input['actor']), 'authorized', $input['code'], true);
    echo json_encode(['result' => 'ok', 'status' => $result->status, 'expires' => $result->access_expires_at?->toIso8601String()]);
} catch (ValidationException $error) {
    echo json_encode(['result' => 'rejected', 'fields' => array_keys($error->errors())]);
}
