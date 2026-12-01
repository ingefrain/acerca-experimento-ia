<?php
require __DIR__.'/test-bootstrap.php';
$app=require dirname(__DIR__,2).'/bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();\Tests\Support\TestDatabaseSafety::install($app);
$d=json_decode($argv[1],true,flags:JSON_THROW_ON_ERROR);
config(['attendance.offline_enabled'=>true,'attendance.collective_enabled'=>true,'attendance.terminals_enabled'=>true,'attendance.enabled'=>true,'attendance.labor_enabled'=>true,'identity.enabled'=>true,'attendance.privacy_enabled'=>true,'attendance.incidents_enabled'=>true,'attendance.journeys_enabled'=>true,'attendance.schedules_enabled'=>true,'attendance.binding_enabled'=>true,'attendance.centers_enabled'=>true,'attendance.marking_enabled'=>true,'attendance.organization_ids'=>$d['organizations']]);
\Carbon\Carbon::setTestNow(\Carbon\Carbon::parse($d['at'],'UTC'));\Carbon\CarbonImmutable::setTestNow(\Carbon\CarbonImmutable::parse($d['at'],'UTC'));
\Illuminate\Support\Facades\DB::select("SELECT set_config('application_name', ?, false)",[$d['name']]);\Illuminate\Support\Facades\DB::statement("SET lock_timeout='40s'");

config(['notifications.web_push.enabled'=>true,'notifications.web_push.transport'=>'simulated','notifications.queue_connection'=>'database']);
try{$u=\App\Models\User::findOrFail($d['actor']);$bus=app(\App\Notifications\WebPush\NoticeBus::class);if($d['operation']==='register')$result=app(\App\Notifications\WebPush\Subscriptions::class)->register($u,$d['org'],hash('sha256','device-'.$u->id),$d['payload']);elseif($d['operation']==='emit')$result=$bus->emit($u,$d['org'],'sync_reminder',$d['subject']);else{$bus->deliver($d['notice']);$result='processed';}echo json_encode(['status'=>200,'result'=>$result]);}catch(\Symfony\Component\HttpKernel\Exception\HttpException $e){echo json_encode(['status'=>$e->getStatusCode()]);}catch(\Throwable $e){fwrite(STDERR,get_class($e).':'.$e->getMessage());exit(1);}
