<?php
// Exercise the real Laravel maintenance commands in an isolated storage directory.
require dirname(__DIR__, 2).'/vendor/autoload.php';
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Symfony\Component\Process\Process;
$root=dirname(__DIR__,2);
$dir=sys_get_temp_dir().'/acerca-maintenance-'.bin2hex(random_bytes(6));
foreach(['framework/views','framework/cache','logs'] as $path)mkdir($dir.'/'.$path,0700,true);
foreach(['APP_CONFIG_CACHE'=>$dir.'/no-config.php','APP_ROUTES_CACHE'=>$dir.'/no-routes.php','VIEW_COMPILED_PATH'=>$dir.'/framework/views','APP_ENV'=>'testing','APP_MAINTENANCE_DRIVER'=>'file','SESSION_DRIVER'=>'array','CACHE_STORE'=>'array','LOG_CHANNEL'=>'stderr','DB_CONNECTION'=>'pgsql','DB_HOST'=>'127.0.0.1','DB_PORT'=>'1'] as $k=>$v){putenv($k.'='.$v);$_ENV[$k]=$_SERVER[$k]=$v;}
$app=require $root.'/bootstrap/app.php';$app->useStoragePath($dir);$app->make(Kernel::class)->bootstrap();
function check($ok,$message){if(!$ok)throw new RuntimeException($message);echo 'PASS '.$message.PHP_EOL;}
$server=null;
try{
 check(Artisan::call('down',['--render'=>'errors::503','--retry'=>60])===0,'artisan down --render in isolated storage');
 $payload=json_decode(file_get_contents($dir.'/framework/down'),true);
 $html=$payload['template'];
 check(str_contains($html,'Estamos realizando mejoras')&&str_contains($html,'data:image/png;base64,'),'Spanish content and embedded official logo');
 check(!preg_match('~(?:src|href)=["\x27]https?://|<script|<link~i',$html),'No external dependencies or scripts');
 check(str_contains($html,'lang="es"')&&str_contains($html,'aria-labelledby="maintenance-title"'),'Accessible document landmarks');
 file_put_contents($dir.'/preview.html',$html);
 // Reuse the exact early-maintenance hook, with only the storage location isolated.
 file_put_contents($dir.'/router.php',"<?php if(file_exists(".var_export($dir.'/framework/maintenance.php',true)."))require ".var_export($dir.'/framework/maintenance.php',true)."; http_response_code(204);");
 $socket=stream_socket_server('tcp://127.0.0.1:0');$address=stream_socket_get_name($socket,false);fclose($socket);
 $server=new Process([PHP_BINARY,'-S',$address,$dir.'/router.php'],$dir);$server->start();
 $ready=false;for($i=0;$i<40;$i++){if($s=@fsockopen(explode(':',$address)[0],(int)explode(':',$address)[1])){fclose($s);$ready=true;break;}usleep(100000);}check($ready,'Isolated HTTP server started');
 foreach(['/login','/admin/plans','/webhooks/mercadopago'] as $uri){
  $context=stream_context_create(['http'=>['ignore_errors'=>true,'method'=>$uri==='/webhooks/mercadopago'?'POST':'GET']]);
  $response=file_get_contents('http://'.$address.$uri,false,$context);
  check(str_contains($http_response_header[0],'503')&&$response===$html,'Prerendered HTTP 503 '.$uri);
  check(in_array('Retry-After: 60',$http_response_header),'Retry-After retained '.$uri);
 }
 check(Artisan::call('up')===0,'artisan up');
 file_get_contents('http://'.$address.'/login',false,stream_context_create(['http'=>['ignore_errors'=>true]]));
 check(str_contains($http_response_header[0],'204')&&!file_exists($dir.'/framework/down'),'Early gate releases requests after up');
 $response=$app->make(\Illuminate\Contracts\Http\Kernel::class)->handle(\Illuminate\Http\Request::create('/up'));
 check($response->getStatusCode()===200,'Laravel health route after up without database');
 echo 'PREVIEW_DIRECTORY='.$dir.PHP_EOL;
}finally{
 if($server)$server->stop();
 if(is_file($dir.'/framework/down'))Artisan::call('up');
 // The preview remains outside the project for responsive inspection.
}
