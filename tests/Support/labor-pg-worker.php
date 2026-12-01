<?php
require __DIR__.'/test-bootstrap.php';
$app=require dirname(__DIR__,2).'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
\Tests\Support\TestDatabaseSafety::install($app);
$d=json_decode($argv[1],true,flags:JSON_THROW_ON_ERROR);
config(['attendance.enabled'=>true,'attendance.labor_enabled'=>true,'identity.enabled'=>true,'attendance.organization_ids'=>$d['organizations']]);
\Illuminate\Support\Facades\DB::select("SELECT set_config('application_name', ?, false)",[$d['name']]);
// Allow both independent Windows processes to bootstrap before the holder releases its lock.
\Illuminate\Support\Facades\DB::statement("SET lock_timeout = '40s'");
try {
    app(\App\Attendance\LaborDomain::class)->execute(\App\Models\User::findOrFail($d['actor']),$d['organization'],$d['operation'],$d['data'],$d['target']??null);
    echo json_encode(['status'=>200]);
} catch(\Illuminate\Validation\ValidationException $e) {echo json_encode(['status'=>422]);}
catch(\Symfony\Component\HttpKernel\Exception\HttpException $e) {echo json_encode(['status'=>$e->getStatusCode()]);}
