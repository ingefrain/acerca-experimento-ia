<?php
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\LaborOfflineController as O;
use App\Http\Middleware\LaborRequest;
Route::prefix('laboral/{org}/captura')->whereNumber('org')->middleware(['auth','auth.session',LaborRequest::class])->group(function(){
 Route::get('/',[O::class,'index'])->name('labor.offline.index');
 Route::get('bootstrap',[O::class,'bootstrap']);
 Route::get('revision',[O::class,'review'])->name('labor.offline.review');
 Route::get('declaraciones',[O::class,'declarations']);
 Route::get('terminal/{terminal}',[O::class,'roster'])->whereNumber('terminal');
 Route::post('terminal/{terminal}/preparar',[O::class,'prepare'])->whereNumber('terminal')->middleware('throttle:10,1');
 Route::post('terminal/{terminal}/colectiva',[O::class,'collective'])->whereNumber('terminal')->middleware('throttle:30,1');
 foreach(['resume','sync','recover','preview','resolve','revoke'] as $action)Route::post($action,[O::class,$action])->middleware('throttle:30,1');
});
