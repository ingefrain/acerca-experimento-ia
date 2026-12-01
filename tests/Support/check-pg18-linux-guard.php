<?php
require dirname(__DIR__, 2).'/vendor/autoload.php';
use Tests\Support\Pg18LinuxEnvironment;

$m=Pg18LinuxEnvironment::manifest();
$valid=['driver'=>'pgsql','host'=>$m['socket'],'port'=>$m['port'],'database'=>$m['database'],
    'username'=>$m['username'],'password'=>'','search_path'=>'public'];
Pg18LinuxEnvironment::assertConnection($valid);
$bad=[['database'=>'acerca_prod'],['database'=>'acerca_sandbox'],['database'=>'clinic'],['database'=>'acerca_dev'],
    ['host'=>'127.0.0.1'],['host'=>'/var/run/postgresql'],['port'=>5432],['username'=>'postgres'],
    ['search_path'=>'other'],['url'=>'postgres://invalid'],['read'=>['host'=>'127.0.0.1']],
    ['write'=>['database'=>'acerca_prod']],['password'=>'unexpected']];
$rejected=0;
foreach($bad as $override) {
    try { Pg18LinuxEnvironment::assertConnection(array_replace($valid,$override)); }
    catch(RuntimeException $e) { $rejected++;continue; }
    throw new RuntimeException('Guard accepted forbidden configuration.');
}
$dsn='pgsql:host='.$m['socket'].';port='.$m['port'].';dbname=';
$pdo=new PDO($dsn.$m['database'],$m['username'],null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$identity=Pg18LinuxEnvironment::verify($pdo);
$denied=[];
foreach(['acerca_prod','acerca_sandbox','clinic','postgres'] as $db) {
    try {new PDO($dsn.$db,$m['username'],null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);}
    catch(PDOException $e) {$denied[]=$db;continue;}
    throw new RuntimeException('Synthetic role reached forbidden database.');
}
echo json_encode(['pre_connection_rejections'=>$rejected,'real_connection_denials'=>$denied,'identity'=>$identity],JSON_PRETTY_PRINT).PHP_EOL;
