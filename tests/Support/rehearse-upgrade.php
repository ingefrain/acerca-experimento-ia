<?php
// Executed only inside the guarded synthetic VPS laboratory.
$release=$argv[1];$phase=$argv[2];$candidate=$argv[3];$private=dirname($candidate).'/evidence';
if(!preg_match('~^/var/lib/acerca-validation/lab-[a-f0-9]{12}/(?:app|old)$~',$release))throw new RuntimeException('Release rejected');
require $release.'/vendor/autoload.php';
foreach(['Pg18LinuxEnvironment','Da01aPostgresEnvironment','TestDatabaseSafety'] as $name)require_once $candidate.'/tests/Support/'.$name.'.php';
foreach(['APP_CONFIG_CACHE'=>'config','APP_ROUTES_CACHE'=>'routes'] as $key=>$kind){$path=$private.'/absent-'.$phase.'-'.$kind.'.php';putenv($key.'='.$path);$_ENV[$key]=$path;$_SERVER[$key]=$path;}
$app=require $release.'/bootstrap/app.php';$app->loadEnvironmentFrom('.env-forbidden-synthetic');
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
\Tests\Support\TestDatabaseSafety::install($app);
use Illuminate\Support\Facades\{DB,Artisan,Hash};
$check=fn($v,$message)=>$v?:throw new RuntimeException($message);
$result=['phase'=>$phase,'identity'=>\Tests\Support\Pg18LinuxEnvironment::verify(DB::connection()->getPdo())];
if (str_starts_with($phase,'recovery-')) {
 config(['identity.enabled'=>true,'attendance.enabled'=>false,'attendance.labor_enabled'=>false,'attendance.portal_enabled'=>false,
  'attendance.privacy_enabled'=>false,'attendance.binding_enabled'=>false,'attendance.centers_enabled'=>false,'attendance.marking_enabled'=>false,
  'session.driver'=>'database','session.secure'=>false,'session.cookie'=>'upgrade_recovery']);
 $login=$phase==='recovery-login';$cookies=$login?[]:json_decode(file_get_contents($private.'/recovery-cookies.json'),true);
 $request=\Illuminate\Http\Request::create('http://localhost'.($login?'/login':'/admin/dashboard'),$login?'POST':'GET',
  $login?['mode'=>'username','username'=>'upgrade.personal','password'=>'SyntheticUpgradeOnly!2026']:[],$cookies,[],['HTTP_ACCEPT'=>'text/html']);
 $kernel=$app->make(\Illuminate\Contracts\Http\Kernel::class);$response=$kernel->handle($request);$kernel->terminate($request,$response);
 $check($response->getStatusCode()===($login?302:200),'Recovery HTTP failed '.$response->getStatusCode());
 if($login){foreach($response->headers->getCookies() as $cookie)$cookies[$cookie->getName()]=$cookie->getValue();file_put_contents($private.'/recovery-cookies.json',json_encode($cookies));chmod($private.'/recovery-cookies.json',0600);}
 else $check(str_contains($response->getContent(),'Organización sintética'),'Recovery identity lost');
 $result+=['http'=>$response->getStatusCode(),'personal_account_enabled'=>true,'labor_enabled'=>false,'verified'=>true];
 echo json_encode($result,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR);exit(0);
}
if($phase==='old-migrate'||str_starts_with($phase,'upgrade')){
 $times=[];$started=[];
 \Illuminate\Support\Facades\Event::listen(\Illuminate\Database\Events\MigrationStarted::class,function($e)use(&$started){$started[get_class($e->migration)]=microtime(true);});
 \Illuminate\Support\Facades\Event::listen(\Illuminate\Database\Events\MigrationEnded::class,function($e)use(&$times,&$started){$name=get_class($e->migration);$times[]=['class'=>$name,'seconds'=>microtime(true)-$started[$name]];});
 if(str_starts_with($phase,'upgrade')){ $before=json_decode(file_get_contents($private.'/before.json'),true);$snapshot=DB::table('sessions')->where('id',$before['session'])->value('payload'); }
 
 $t=microtime(true);
 if($phase==='upgrade-exact'){
  $runner=require $candidate.'/scripts/operacion/atomic_demo_v2/labor_migrations.php';
  $inventory=[];foreach(glob($candidate.'/database/migrations/2026_11_2[89]_*.php') as $path)$inventory['database/migrations/'.basename($path)]=hash_file('sha256',$path);ksort($inventory);
  $history=DB::table('migrations')->orderBy('migration')->get(['migration','batch'])->map(fn($r)=>(array)$r)->all();
  $contract=['before_count'=>61,'after_count'=>80,'migrations_allowed'=>true,'migrations'=>$inventory,'lock_timeout_ms'=>3000,'statement_timeout_ms'=>60000,'history_sha256'=>hash('sha256',json_encode($history,JSON_THROW_ON_ERROR))];
  $identity=fn()=>\Tests\Support\Pg18LinuxEnvironment::verify(DB::connection()->getPdo());
  $bad=$contract;$bad['migrations'][array_key_first($inventory)]=str_repeat('0',64);$rejected=[];
  try{$runner($app,$bad,$identity);}catch(RuntimeException $e){$check($e->getMessage()==='MIGRATION_CHANGED','Wrong changed-content refusal');$rejected[]='changed-content';}
  $m=\Tests\Support\Pg18LinuxEnvironment::manifest();
  $other=new PDO('pgsql:host='.$m['socket'].';port='.$m['port'].';dbname='.$m['database'],$m['username'],null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
  $other->query('SELECT pg_advisory_lock(2050329,506)');
  try{$runner($app,$contract,$identity);}catch(RuntimeException $e){$check($e->getMessage()==='OTHER_LABOR_MIGRATION_RUNNING','Wrong lock refusal');$rejected[]='concurrent-runner';}
  $other->query('SELECT pg_advisory_unlock(2050329,506)');$other=null;
  $check(DB::table('migrations')->count()===61 && count($rejected)===2,'Guard changed schema');
  $prior=DB::selectOne("SELECT current_setting('lock_timeout') l,current_setting('statement_timeout') s");
  $result['runner']=$runner($app,$contract,$identity);
  try{$runner($app,$contract,$identity);}catch(RuntimeException $e){$check($e->getMessage()==='HISTORY_CHANGED','Wrong replay refusal');$rejected[]='already-migrated';}
  $after=DB::selectOne("SELECT current_setting('lock_timeout') l,current_setting('statement_timeout') s");
  $check($prior==$after && count($rejected)===3,'Limits not restored or guards missing');
  $result['runner_guard_rejections']=$rejected;$result['timeouts_restored']=true;
 }else{$check(Artisan::call('migrate',['--force'=>true])===0,'Migration failed');}

 $result+=['seconds'=>microtime(true)-$t,'count'=>DB::table('migrations')->count(),'output'=>Artisan::output(),'migration_times'=>$times];
 $check($result['count']===($phase==='old-migrate'?61:80),'Unexpected migration count');
 if(str_starts_with($phase,'upgrade')){
  $before=json_decode(file_get_contents($private.'/before.json'),true);
  $check(DB::table('sessions')->where('id',$before['session'])->value('payload')===$snapshot,'Session changed during migration');
  $check(DB::table('users')->where('id',$before['user'])->value('password')===$before['password_hash'],'Password changed');
  $check(DB::table('users')->where('id',$before['user'])->value('auth_identity_mode')==='legacy','Legacy default missing');
  $result['legacy_session_payload_unchanged']=true;$result['legacy_password_unchanged']=true;
  // A future personal identity exercises nullable email against previous administrative views.
  $u=new \App\Models\User(['name'=>'Personal sintético de actualización','password'=>'SyntheticUpgradeOnly!2026']);
  $u->forceFill(['email'=>null,'username'=>'upgrade.personal','auth_identity_mode'=>'personal','credential_version'=>1,'welcome_seen_at'=>now()])->save();
  $org=\App\Models\Organization::findOrFail($before['org']);$org->users()->attach($u,['role'=>'organization_viewer','is_active'=>true]);
 }
}else{
 config(['session.driver'=>'database','session.secure'=>false,'session.cookie'=>'upgrade_session']);
 $cookies=[];
 if(str_starts_with($phase,'old-login')){
  if($phase==='old-login-existing'){
   $prior=json_decode(file_get_contents($private.'/before.json'),true);$u=\App\Models\User::findOrFail($prior['user']);$org=\App\Models\Organization::findOrFail($prior['org']);
   DB::table('users')->where('id',$u->id)->update(['credential_version'=>1,'is_super_admin'=>false]);
  }else{
  $u=\App\Models\User::create(['name'=>'Administrador sintético','email'=>'upgrade-admin@example.test','password'=>'SyntheticUpgradeOnly!2026']);
  $u->forceFill(['welcome_seen_at'=>now()])->save();
  $org=\App\Models\Organization::create(['name'=>'Organización sintética de actualización','slug'=>'synthetic-upgrade']);
  $org->users()->attach($u,['role'=>'organization_admin','is_active'=>true]);
  }
 }else{
  $before=json_decode(file_get_contents($private.'/before.json'),true);$cookies=$before['cookies'];
  if($phase==='old-members-after')DB::table('users')->where('id',$before['user'])->update(['is_super_admin'=>true]);
  if($phase==='old-revoked-session')DB::table('users')->where('id',$before['user'])->increment('credential_version');
 }
 $kernel=$app->make(\Illuminate\Contracts\Http\Kernel::class);
 $request=\Illuminate\Http\Request::create('http://localhost'.(str_starts_with($phase,'old-login')?'/login':($phase==='old-members-after'?'/admin/organizations/'.$before['org'].'/users':'/admin/dashboard')),str_starts_with($phase,'old-login')?'POST':'GET',
   str_starts_with($phase,'old-login')?['email'=>'upgrade-admin@example.test','password'=>'SyntheticUpgradeOnly!2026','remember'=>'1']:[],$cookies,[],['HTTP_ACCEPT'=>'text/html']);
 $response=$kernel->handle($request);$kernel->terminate($request,$response);
 $check($response->getStatusCode()===((str_starts_with($phase,'old-login')||$phase==='candidate-revoked-session')?302:200),'HTTP failed '.$response->getStatusCode());
 if(str_starts_with($phase,'old-login')){
  foreach($response->headers->getCookies() as $cookie)$cookies[$cookie->getName()]=$cookie->getValue();
  $session=DB::table('sessions')->where('id',$request->session()->getId())->first();$check($session!==null,'Session not persisted');
  $cookies=array_filter($cookies,fn($key)=>$key==='upgrade_session',ARRAY_FILTER_USE_KEY);
  file_put_contents($private.'/before.json',json_encode(['user'=>$u->id,'org'=>$org->id,'password_hash'=>$u->password,'session'=>$session->id,'payload'=>$session->payload,'cookies'=>$cookies]));
  chmod($private.'/before.json',0600);
 }
 $result+=['http'=>$response->getStatusCode(),'session_resumed'=>$phase!=='old-login','contains_organization'=>str_contains($response->getContent(),'Organización sintética')];
 if(!str_starts_with($phase,'old-login')&&!in_array($phase,['old-revoked-session','candidate-revoked-session'],true))$check($result['contains_organization'],'Wrong session identity');
 if($phase==='old-revoked-session')$result['legacy_ignores_credential_version']=true;
 if($phase==='candidate-revoked-session'){$check(str_ends_with($response->headers->get('Location'),'/login'),'Revoked session not rejected');$result['revoked_session_rejected']=true;}
}
$result['verified']=true;
echo json_encode($result,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
