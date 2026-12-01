<?php

require dirname(__DIR__, 2).'/vendor/autoload.php';
// This runs before Laravel bootstraps, including in independent workers.
foreach (['APP_CONFIG_CACHE'=>'config', 'APP_ROUTES_CACHE'=>'routes'] as $key=>$kind) {
    $path = sys_get_temp_dir().'/acerca-testing-no-'.$kind.'-'.getmypid().'.php';
    if (file_exists($path)) throw new RuntimeException('Unexpected test cache file.');
    putenv($key.'='.$path); $_ENV[$key]=$path; $_SERVER[$key]=$path;
}
if (getenv('APP_ENV') !== 'testing') throw new RuntimeException('APP_ENV must be testing.');
