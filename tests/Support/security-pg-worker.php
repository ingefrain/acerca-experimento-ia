<?php
use Illuminate\Support\Facades\DB;
function securityWorker(array $d,$input,$output):void {
\Tests\Support\Pg18LinuxEnvironment::verify(DB::reconnect()->getPdo());
\Carbon\Carbon::setTestNow('2026-12-01 12:00:00 UTC');\Carbon\CarbonImmutable::setTestNow('2026-12-01 12:00:00 UTC');
foreach(['enabled','labor_enabled','portal_enabled','privacy_enabled','binding_enabled','centers_enabled','marking_enabled','security_management_enabled','terminals_enabled'] as $flag)config(['attendance.'.$flag=>true]);config(['identity.enabled'=>true,'attendance.organization_ids'=>$d['organizations'],'attendance.geolocation_enabled'=>$d['geo']??false]);
DB::select("SELECT set_config('application_name',?,false)",[$d['name']]);DB::statement("SET lock_timeout='40s'");$queries=0;DB::listen(function()use(&$queries){$queries++;});
fwrite($output,json_encode(['ready'=>true,'pid'=>DB::selectOne('SELECT pg_backend_pid() AS pid')->pid])."\n");fflush($output);if(trim(fgets($input))!=='go')exit(3);$start=microtime(true);
try{$value=match($d['op']??'mark'){
 'geo_baseline'=>DB::transaction(fn()=>DB::table('organizations')->where('id',$d['org'])->lockForUpdate()->first()),
 'mark'=>app(\App\Attendance\LaborAttendance::class)->mark($d['org'],$d['secret'],$d['data']),
 'change'=>app(\App\Attendance\Security\ProfileAccess::class)->execute(\App\Models\User::findOrFail($d['actor']),$d['org'],$d['token']),
 'terminal'=>app(\App\Attendance\LaborTerminals::class)->activate(\App\Models\User::findOrFail($d['actor']),$d['org'],['point_id'=>$d['point'],'label'=>'Terminal ficticia concurrente','mode'=>'portable','challenge_seconds'=>30]),
};$result=['status'=>200,'result'=>is_object($value)?($value->result??'ok'):'ok','id'=>is_object($value)?$value->id:($value['id']??null)];}
catch(\Symfony\Component\HttpKernel\Exception\HttpException $e){$result=['status'=>$e->getStatusCode(),'result'=>'denied'];}
catch(\Throwable $e){$result=['status'=>500,'error'=>get_class($e),'message'=>$e->getMessage()];}
fwrite($output,json_encode($result+['start'=>$start,'commit'=>microtime(true),'milliseconds'=>round((microtime(true)-$start)*1000,3),'queries'=>$queries])."\n");fflush($output);
}
