<?php

require __DIR__.'/test-bootstrap.php';

$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
\Tests\Support\TestDatabaseSafety::install($app);
$input = json_decode($argv[1], true, flags: JSON_THROW_ON_ERROR);
config(['attendance.enabled' => true, 'attendance.organization_ids' => $input['organizations']]);
\Illuminate\Support\Facades\DB::select("SELECT set_config('application_name', ?, false)", [$input['name']]);
$actor = \App\Models\User::findOrFail($input['actor']);
$service = app(\App\Attendance\EmployeeAccess::class);
try {
    match ($input['operation']) {
        'propose' => $service->propose($actor, $input['organization'], $input['target']),
        'accept' => $service->accept($actor, $input['organization'], $input['grant'], $input['revision'], 'password'),
        'revoke' => $service->change($actor, $input['organization'], $input['grant'], $input['revision'], 'security_revoked'),
        'password' => $service->changePassword($actor, $input['organization'], 'password', 'ConcurrentPassword2026'),
        default => throw new RuntimeException('Unknown worker operation'),
    };
    echo json_encode(['status' => 200]);
} catch (\Illuminate\Validation\ValidationException $error) {
    echo json_encode(['status' => 422]);
} catch (\Symfony\Component\HttpKernel\Exception\HttpException $error) {
    echo json_encode(['status' => $error->getStatusCode()]);
}
