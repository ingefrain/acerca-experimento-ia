<?php
require __DIR__.'/test-bootstrap.php';
$app=require dirname(__DIR__,2).'/bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();\Tests\Support\TestDatabaseSafety::install($app);
$d=json_decode($argv[1],true,flags:JSON_THROW_ON_ERROR);
config(['attendance.enabled'=>true,'attendance.labor_enabled'=>true,'identity.enabled'=>true,'attendance.privacy_enabled'=>true,'attendance.incidents_enabled'=>true,'attendance.journeys_enabled'=>true,'attendance.schedules_enabled'=>true,'attendance.binding_enabled'=>true,'attendance.centers_enabled'=>true,'attendance.marking_enabled'=>true,'attendance.organization_ids'=>$d['organizations']]);
\Carbon\Carbon::setTestNow(\Carbon\Carbon::parse($d['at'],'UTC'));\Carbon\CarbonImmutable::setTestNow(\Carbon\CarbonImmutable::parse($d['at'],'UTC'));
\Illuminate\Support\Facades\DB::select("SELECT set_config('application_name', ?, false)",[$d['name']]);\Illuminate\Support\Facades\DB::statement("SET lock_timeout='40s'");
try {if(in_array($d['operation'],['decide','correct']))$result=app(\App\Attendance\Incidents\IncidentService::class)->{$d['operation']}(\App\Models\User::findOrFail($d['actor']),$d['org'],$d['subject'],$d['data']);elseif($d['operation']==='calculate')$result=app(\App\Attendance\Journeys\JourneyCalculator::class)->calculate(\App\Models\User::findOrFail($d['actor']),$d['org'],$d['employment']);else $result=app(\App\Attendance\LaborAttendance::class)->mark($d['org'],$d['secret'],$d['data']);echo json_encode(['status'=>200,'result'=>$result]);}
catch(\Symfony\Component\HttpKernel\Exception\HttpException $e){echo json_encode(['status'=>$e->getStatusCode()]);}
