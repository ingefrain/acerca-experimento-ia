<?php
require __DIR__.'/test-bootstrap.php';
$app=require dirname(__DIR__,2).'/bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
\Tests\Support\TestDatabaseSafety::install($app);
$d=json_decode($argv[1],true,flags:JSON_THROW_ON_ERROR);
config(['attendance.terminals_enabled'=>true,'attendance.geolocation_enabled'=>false,'attendance.enabled'=>true,'attendance.labor_enabled'=>true,'identity.enabled'=>true,'attendance.privacy_enabled'=>true,'attendance.binding_enabled'=>true,'attendance.centers_enabled'=>true,'attendance.marking_enabled'=>true,'attendance.organization_ids'=>$d['organizations']]);
\Illuminate\Support\Facades\DB::select("SELECT set_config('application_name', ?, false)",[$d['name']]);
\Illuminate\Support\Facades\DB::statement("SET lock_timeout = '40s'");
try {
 $result=match($d['operation']){
  'terminal'=>app(\App\Attendance\LaborAttendance::class)->terminalMark($d['organization'],$d['secret'],$d['data']),
  'mark'=>app(\App\Attendance\LaborAttendance::class)->mark($d['organization'],$d['secret'],$d['data']),
  'consume'=>app(\App\Attendance\LaborBinding::class)->consume(\App\Models\User::findOrFail($d['actor']),$d['organization'],$d['request'],$d['nonce']),
  'receive'=>app(\App\Attendance\LaborPrivacy::class)->receive(\App\Models\User::findOrFail($d['actor']),$d['organization'],$d['notice'],$d['hash']),
 };
 echo json_encode(['status'=>200,'id'=>is_object($result)?$result->id:$result['id']]);
} catch(\Illuminate\Validation\ValidationException $e){echo json_encode(['status'=>422]);}
catch(\Symfony\Component\HttpKernel\Exception\HttpException $e){echo json_encode(['status'=>$e->getStatusCode()]);}
