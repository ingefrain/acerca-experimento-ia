<?php
require __DIR__.'/test-bootstrap.php';
$app=require dirname(__DIR__,2).'/bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();\Tests\Support\TestDatabaseSafety::install($app);
$d=json_decode($argv[1],true,flags:JSON_THROW_ON_ERROR);
config(['attendance.enabled'=>true,'attendance.labor_enabled'=>true,'attendance.portal_enabled'=>true,'identity.enabled'=>true,'attendance.privacy_enabled'=>true,'attendance.binding_enabled'=>true,'attendance.centers_enabled'=>true,'attendance.marking_enabled'=>true,'attendance.schedules_enabled'=>true,'attendance.organization_ids'=>$d['organizations']]);
\Carbon\Carbon::setTestNow(\Carbon\Carbon::parse($d['now']));\Carbon\CarbonImmutable::setTestNow(\Carbon\CarbonImmutable::parse($d['now']));
\Illuminate\Support\Facades\DB::select("SELECT set_config('application_name', ?, false)",[$d['name']]);\Illuminate\Support\Facades\DB::statement("SET lock_timeout='35s'");
try{
 if($d['operation']==='mark')app(\App\Attendance\LaborAttendance::class)->mark($d['org'],$d['secret'],$d['data']);
 elseif($d['operation']==='save')app(\App\Attendance\Schedules\LaborSchedules::class)->execute(\App\Models\User::findOrFail($d['actor']),$d['org'],$d['data'],$d['preview']);
 elseif($d['operation']==='sql')\Illuminate\Support\Facades\DB::table('labor_schedule_assignments')->insert($d['data']);
 echo json_encode(['status'=>200]);
}catch(\Illuminate\Validation\ValidationException){echo json_encode(['status'=>422]);}catch(\Symfony\Component\HttpKernel\Exception\HttpException $e){echo json_encode(['status'=>$e->getStatusCode()]);}catch(\Illuminate\Database\QueryException $e){echo json_encode(['status'=>409,'sqlstate'=>$e->errorInfo[0]??null]);}
