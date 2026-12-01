<?php

require dirname(__DIR__, 2).'/vendor/autoload.php';

use App\Models\LoyaltyCustomer;
use App\Models\User;
use App\Services\LoyaltyVisitRequests;
use Illuminate\Validation\ValidationException;
use Tests\Support\LoyaltyRequestPostgresEnvironment;

$input = json_decode(stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR);
LoyaltyRequestPostgresEnvironment::boot($input['schema'], $input['name']);
try {
    $service = app(LoyaltyVisitRequests::class);
    $result = match ($input['action']) {
        'create' => $service->createForVerifiedCustomer($input['org'], LoyaltyCustomer::findOrFail($input['customer']), $input['key']),
        'approve' => $service->approve($input['org'], $input['request'], User::findOrFail($input['user'])),
        'reject' => $service->reject($input['org'], $input['request'], User::findOrFail($input['user'])),
    };
    echo json_encode(['result' => 'ok', 'id' => $result->id, 'status' => $result->status, 'visit' => $result->loyalty_visit_id]);
} catch (ValidationException $error) {
    echo json_encode(['result' => 'rejected', 'fields' => array_keys($error->errors())]);
}
