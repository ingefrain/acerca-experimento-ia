<?php
// Opt-in PostgreSQL admission race. Own random schema and private storage only.
require dirname(__DIR__,2).'/vendor/autoload.php';
$root=dirname(__DIR__,2);
$settings=Dotenv\Dotenv::parse(file_get_contents($root.'/.env.testing'));
if(($settings['DB_DATABASE']??'')!=='acerca_test'||($settings['DB_USERNAME']??'')!=='acerca_test_runner'||($settings['DB_HOST']??'')!=='127.0.0.1')throw new RuntimeException('Unsafe testing identity');
$schema=getenv('PDF_RACE_SCHEMA');
if($schema){
    if(!preg_match('/\Amenus_test_[a-f0-9]{12}\z/',$schema))throw new RuntimeException('Unsafe schema');
    $dir=getenv('PDF_RACE_DIR');
    foreach(['APP_ENV'=>'testing','DB_CONNECTION'=>'pgsql','DB_DATABASE'=>'acerca_test','DB_USERNAME'=>'acerca_test_runner','DB_PASSWORD'=>$settings['DB_PASSWORD'],'DB_HOST'=>'127.0.0.1','DB_PORT'=>'5432','DB_SEARCH_PATH'=>$schema,'DB_URL'=>'','APP_CONFIG_CACHE'=>$dir.'/no-config.php','APP_ROUTES_CACHE'=>$dir.'/no-routes.php','CACHE_STORE'=>'array','MAIL_MAILER'=>'array','QUEUE_CONNECTION'=>'sync','NOTIFICATIONS_EMAIL_ENABLED'=>'false','NOTIFICATIONS_INTERNAL_ENABLED'=>'false','TELEGRAM_ENABLED'=>'false'] as $key=>$value){putenv($key.'='.$value);$_ENV[$key]=$_SERVER[$key]=$value;}
    $app=require $root.'/bootstrap/app.php';$app->useStoragePath($dir.'/storage');$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    $identity=Illuminate\Support\Facades\DB::selectOne('select current_database() db,current_schema() schema,current_user role');
    if($identity->db!=='acerca_test'||$identity->schema!==$schema||$identity->role!=='acerca_test_runner')throw new RuntimeException('Wrong effective identity');
    if(($argv[1]??'')==='seed'){
        Illuminate\Support\Facades\Artisan::call('migrate',['--force'=>true]);
        $u=App\Models\User::factory()->superAdmin()->create();
        foreach([1,2] as $n){$o=App\Models\Organization::create(['name'=>'Race '.$n,'slug'=>'race-'.$n]);$m=App\Models\Menu::create(['organization_id'=>$o->id,'name'=>'Race','slug'=>'race-'.$n]);$m->mediaVersions()->create(['mode'=>'pdf','status'=>'draft','created_by'=>$u->id]);}
        exit;
    }
    $label=$argv[2];touch($dir.'/ready-'.$label);$deadline=microtime(true)+15;
    while(!is_file($dir.'/go')){if(microtime(true)>$deadline)throw new RuntimeException('Barrier timeout');usleep(10000);}
    config(['menu_pdf.max_pending'=>(int)getenv('PDF_RACE_LIMIT')]);
    try{
        $menu=App\Models\Menu::findOrFail((int)$argv[3]);$version=$menu->mediaVersions()->firstOrFail();
        $job=app(App\Services\MenuPdfJobs::class)->enqueue($menu,$version->id,new Illuminate\Http\UploadedFile(getenv('PDF_RACE_SOURCE'),'race.pdf','application/pdf',null,true),(string)Illuminate\Support\Str::uuid(),'draft',1);
        echo json_encode(['status'=>202,'job'=>$job->id]);
    }catch(Symfony\Component\HttpKernel\Exception\HttpException $e){echo json_encode(['status'=>$e->getStatusCode()]);}
    exit;
}
$pdo=new PDO('pgsql:host=127.0.0.1;port=5432;dbname=acerca_test',$settings['DB_USERNAME'],$settings['DB_PASSWORD'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
if($pdo->query('select current_database()')->fetchColumn()!=='acerca_test')throw new RuntimeException('Wrong database');
$source=getenv('PDF_RACE_SOURCE');if(!$source||!is_file($source))throw new RuntimeException('Provide PDF_RACE_SOURCE');
$results=[];
foreach([['limit'=>2,'menus'=>[1,2],'expect'=>[202,202]],['limit'=>1,'menus'=>[1,2],'expect'=>[202,429]],['limit'=>4,'menus'=>[1,1],'expect'=>[202,409]]] as $case){
    $schema='menus_test_'.bin2hex(random_bytes(6));$dir=sys_get_temp_dir().'/pdf-admission-'.$schema;mkdir($dir,0700,true);
    foreach(['framework/cache/data','framework/views','framework/sessions','logs','app/private'] as $part)mkdir($dir.'/storage/'.$part,0700,true);
    $pdo->exec('CREATE SCHEMA "'.$schema.'"');
    $env=['PDF_RACE_SCHEMA'=>$schema,'PDF_RACE_DIR'=>$dir,'PDF_RACE_SOURCE'=>$source,'PDF_RACE_LIMIT'=>(string)$case['limit']];$workers=[];
    try{
        $seed=new Symfony\Component\Process\Process([PHP_BINARY,__FILE__,'seed'],$root,$env);$seed->setTimeout(120);$seed->mustRun();
        foreach($case['menus'] as $index=>$menu){$p=new Symfony\Component\Process\Process([PHP_BINARY,__FILE__,'worker',(string)$index,(string)$menu],$root,$env);$p->setTimeout(30);$p->start();$workers[]=$p;}
        $deadline=microtime(true)+15;while(!is_file($dir.'/ready-0')||!is_file($dir.'/ready-1')){if(microtime(true)>$deadline)throw new RuntimeException('Workers failed barrier');usleep(10000);}
        touch($dir.'/go');$statuses=[];foreach($workers as $p){$p->wait();if(!$p->isSuccessful())throw new RuntimeException('Worker failed');$statuses[]=json_decode($p->getOutput(),true,32,JSON_THROW_ON_ERROR)['status'];}
        sort($statuses);if($statuses!==$case['expect'])throw new RuntimeException('Admission invariant failed: '.json_encode($statuses));
        $results[]=['limit'=>$case['limit'],'menus'=>$case['menus'],'statuses'=>$statuses];
    }finally{
        foreach($workers as $p)if($p->isRunning())$p->stop(1);
        if($pdo->query('select current_database()')->fetchColumn()!=='acerca_test')throw new RuntimeException('Unsafe cleanup');
        $pdo->exec('DROP SCHEMA "'.$schema.'" CASCADE');
    }
}
echo json_encode($results,JSON_PRETTY_PRINT).PHP_EOL;
