<?php
require dirname(__DIR__,2).'/vendor/autoload.php';
$in=json_decode(stream_get_contents(STDIN),true,32,JSON_THROW_ON_ERROR);
Tests\Support\LoyaltyRequestPostgresEnvironment::boot($in['schema'],$in['name']);
Carbon\Carbon::setTestNow($in['now']);
$org=App\Models\Organization::findOrFail($in['organization']);
if (($in['action'] ?? '') === 'select') {
    try { echo app(App\Services\FreeTrial::class)->select($org,$in['plan'],$in['selection'],'Concurrent preference')->id; }
    catch (Illuminate\Validation\ValidationException $e) { echo 'rejected'; }
    exit;
}
try {
    $charge=app(App\Services\FreeTrial::class)->prepareFirstCharge($org,$in['selection'],$in['quote']);
    echo $charge->id;
} catch (Illuminate\Validation\ValidationException $e) { echo 'rejected'; }
