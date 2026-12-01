<?php
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\WebPushController as P;
Route::prefix('laboral/{org}/avisos')->whereNumber('org')->middleware(['auth','auth.session',\App\Http\Middleware\LaborRequest::class])->group(function(){
 Route::get('preferencias',[P::class,'state'])->name('labor.push.preferences');
 Route::post('suscribir',[P::class,'subscribe'])->middleware('throttle:10,1');
 Route::post('preferencias',[P::class,'preference'])->middleware('throttle:30,1');
 Route::post('revisar',[P::class,'refresh'])->middleware('throttle:5,1');
 Route::post('finalizar-recordatorios',[P::class,'finish'])->middleware('throttle:10,1');
 Route::post('{subscription}/revocar',[P::class,'revoke'])->whereNumber('subscription')->middleware('throttle:10,1');
 Route::get('notificacion/{notice}',[P::class,'open'])->whereUuid('notice')->name('labor.push.open');
});
