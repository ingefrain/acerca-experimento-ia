<?php

require __DIR__.'/test-bootstrap.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
\Tests\Support\TestDatabaseSafety::install($app);
$input = json_decode($argv[1], true, flags: JSON_THROW_ON_ERROR);
config(['identity.enabled'=>true,'attendance.enabled'=>true,'attendance.organization_ids'=>$input['organizations'],
    'notifications.email_enabled'=>false]);
\Illuminate\Support\Facades\DB::select("SELECT set_config('application_name', ?, false)", [$input['name']]);
$actor = \App\Models\User::findOrFail($input['actor']);
try {
    match ($input['operation']) {
        'number' => app(\App\Identity\EmployeeNumbers::class)->reserve($actor,$input['organization'],$input['number'] ?? null),
        'issue' => app(\App\Identity\EmployeeInvitations::class)->issue($actor,$input['organization'],$input['identifier'],'qr',null),
        'consume' => app(\App\Identity\EmployeeInvitations::class)->consume($input['token'],null,['name'=>'Concurrencia ficticia','username'=>$input['username'] ?? 'concurrente','password'=>'IdentityPassword2026']),
        'reset_code' => app(\App\Identity\AccountRecovery::class)->resetCode($input['username'],$input['code'],'ConcurrentPassword2026'),
        'reset' => app(\App\Identity\AccountRecovery::class)->reset($input['token'],'ConcurrentPassword2026'),
        'verify' => app(\App\Identity\PersonalIdentity::class)->verifyEmail($actor,$input['token']),
        'propose' => app(\App\Attendance\EmployeeAccess::class)->propose($actor,$input['organization'],$input['target']),
        default => throw new RuntimeException('Unknown identity worker operation'),
    };
    echo json_encode(['status'=>200]);
} catch (\Illuminate\Validation\ValidationException $e) {
    echo json_encode(['status'=>422]);
} catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
    echo json_encode(['status'=>$e->getStatusCode()]);
}
