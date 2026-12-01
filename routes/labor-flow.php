<?php
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\LaborPrivacyController as P;
use App\Http\Middleware\LaborRequest;
Route::prefix('laboral/{org}')->whereNumber('org')->name('labor.flow.')->middleware(['auth','auth.session',LaborRequest::class])->group(function(){
 Route::get('incorporacion/usuarios/{user}',[\App\Http\Controllers\LaborAccessController::class,'show'])->whereNumber('user')->name('access.user');
 Route::post('incorporacion/revisar',[\App\Http\Controllers\LaborAccessController::class,'preview'])->middleware('throttle:30,1')->name('access.preview');
 Route::post('incorporacion/confirmar',[\App\Http\Controllers\LaborAccessController::class,'confirm'])->middleware('throttle:10,1')->name('access.confirm');
 Route::post('incorporacion/usuarios/{user}/{authority}/revocar',[\App\Http\Controllers\LaborAccessController::class,'revoke'])->whereNumber('user')->whereNumber('authority')->middleware('throttle:10,1')->name('access.revoke');
 Route::get('privacidad',[P::class,'directory'])->name('privacy.directory');
 Route::get('avisos',[P::class,'index'])->name('notices');
 Route::get('avisos/{notice}',[P::class,'show'])->whereNumber('notice')->name('notice');
 Route::post('avisos/{notice}/recibir',[P::class,'receive'])->whereNumber('notice')->middleware('throttle:10,1')->name('receive');
 Route::get('patronales/{employer}/privacidad',[P::class,'manage'])->whereNumber('employer')->name('privacy.manage');
 Route::post('patronales/{employer}/privacidad',[P::class,'save'])->whereNumber('employer')->middleware('throttle:20,1')->name('privacy.save');
 Route::post('patronales/{employer}/privacidad/publicar',[P::class,'publish'])->whereNumber('employer')->middleware('throttle:5,1')->name('privacy.publish');
 Route::get('incorporacion',[\App\Http\Controllers\LaborAccessController::class,'index'])->name('onboarding');
 Route::post('facultades',[P::class,'grant'])->middleware('throttle:10,1')->name('authority.grant');
 Route::post('facultades/{authority}/revocar',[P::class,'revoke'])->whereNumber('authority')->middleware('throttle:10,1')->name('authority.revoke');
});

Route::prefix('laboral/{org}')->whereNumber('org')->name('labor.flow.')->middleware(['auth','auth.session',LaborRequest::class])->group(function(){
 $c=\App\Http\Controllers\LaborBindingController::class;
 Route::get('navegador',[$c,'show'])->name('binding');
 Route::post('navegador/solicitar',[$c,'request'])->middleware('throttle:10,1')->name('binding.request');
 Route::post('navegador/consumir',[$c,'consume'])->middleware('throttle:10,1')->name('binding.consume');
 Route::post('navegador/{credential}/revocar',[$c,'revoke'])->whereNumber('credential')->middleware('throttle:10,1')->name('binding.revoke');
 Route::get('solicitudes',[$c,'queue'])->name('binding.queue');
 Route::post('solicitudes/{binding}',[$c,'decide'])->whereNumber('binding')->middleware('throttle:20,1')->name('binding.decide');
 Route::post('vinculacion/configuracion',[$c,'configure'])->middleware('throttle:5,1')->name('binding.configure');
});

Route::get('a/{plate}',[\App\Http\Controllers\LaborCenterController::class,'publicPlate'])->where('plate','[a-f0-9]{40}')->middleware(LaborRequest::class)->name('labor.plate');
Route::get('a/{plate}/qr',[\App\Http\Controllers\LaborCenterController::class,'qr'])->where('plate','[a-f0-9]{40}')->middleware(LaborRequest::class)->name('labor.plate.qr');
Route::prefix('laboral/{org}')->whereNumber('org')->name('labor.flow.')->middleware(LaborRequest::class)->group(function(){
 Route::get('centros',[\App\Http\Controllers\LaborCenterController::class,'index'])->middleware(['auth','auth.session'])->name('centers');
 Route::get('centros/{center}',[\App\Http\Controllers\LaborCenterController::class,'index'])->whereNumber('center')->middleware(['auth','auth.session'])->name('center');
 Route::post('centros',[\App\Http\Controllers\LaborCenterController::class,'mutate'])->middleware(['auth','auth.session','throttle:30,1'])->name('centers.mutate');
 Route::get('checar/{plate}',[\App\Http\Controllers\LaborAttendanceController::class,'show'])->where('plate','[a-f0-9]{40}')->name('mark.show');
 Route::post('checar',[\App\Http\Controllers\LaborAttendanceController::class,'mark'])->middleware('throttle:60,1')->name('mark');
 Route::get('comprobantes/{command}',[\App\Http\Controllers\LaborAttendanceController::class,'receipt'])->whereUuid('command')->name('receipt');
 Route::get('historial',[\App\Http\Controllers\LaborAttendanceController::class,'history'])->middleware(['auth','auth.session'])->name('history');
});

Route::prefix('laboral/{org}')->whereNumber('org')->name('labor.flow.')->middleware(['auth','auth.session',LaborRequest::class])->group(function(){
 Route::post('patronales/{employer}/privacidad/entrega',[P::class,'assisted'])->whereNumber('employer')->middleware('throttle:10,1')->name('privacy.assisted');
 Route::get('facultades',[P::class,'authorities'])->name('authorities');
 Route::post('facultades/delegar',[P::class,'delegate'])->middleware('throttle:10,1')->name('authority.delegate');
});

Route::get('laboral',[P::class,'hub'])->middleware(['auth','auth.session',LaborRequest::class])->name('labor.flow.hub');

Route::prefix('laboral/{org}/ubicacion')->whereNumber('org')->name('labor.flow.')->middleware(['auth','auth.session',LaborRequest::class])->group(function(){
 Route::get('/',[\App\Http\Controllers\LaborGeoController::class,'index'])->name('geo');
 Route::post('/',[\App\Http\Controllers\LaborGeoController::class,'save'])->middleware('throttle:20,1')->name('geo.save');
});

Route::prefix('laboral/{org}/terminal')->whereNumber('org')->name('labor.flow.terminal.')->middleware(LaborRequest::class)->group(function(){
 $c=\App\Http\Controllers\LaborTerminalController::class;
 Route::middleware(['auth','auth.session'])->group(function()use($c){
  Route::get('administrar',[$c,'index'])->name('index');Route::post('activar',[$c,'activate'])->middleware('throttle:labor-terminal-10')->name('activate');
  Route::post('limpiar',[$c,'cancel'])->name('cancel');
  Route::get('/',[$c,'show'])->name('show');Route::post('asistir',[$c,'assist'])->middleware('throttle:labor-terminal-30')->name('assist');Route::post('marcar',[$c,'mark'])->middleware('throttle:labor-terminal-60')->name('mark');
  Route::post('qr',[$c,'challenge'])->middleware('throttle:labor-terminal-10')->name('challenge');Route::post('{terminal}/revocar',[$c,'revoke'])->whereNumber('terminal')->name('revoke');Route::post('pin',[$c,'pin'])->middleware('throttle:labor-terminal-10')->name('pin');
 });
 Route::post('kiosco/limpiar',[$c,'cancel'])->name('kiosk.cancel');
 Route::get('kiosco',[$c,'show'])->name('kiosk');Route::post('kiosco/identificar',[$c,'identify'])->middleware('throttle:labor-terminal-40')->name('kiosk.identify');Route::post('kiosco/marcar',[$c,'mark'])->middleware('throttle:labor-terminal-60')->name('kiosk.mark');
 Route::get('salir',[$c,'exitForm'])->name('exit');Route::post('salir',[$c,'exit'])->middleware('throttle:labor-terminal-5')->name('exit.confirm');
 Route::get('qr/{token}',[$c,'scan'])->where('token','[a-f0-9]{64}')->name('scan');
});

Route::get('laboral/{org}/preparar/{center?}',[\App\Http\Controllers\LaborWizardController::class,'show'])->whereNumber('org')->whereNumber('center')->middleware(['auth','auth.session',LaborRequest::class])->name('labor.wizard');

Route::prefix('laboral/{org}/accesos')->whereNumber('org')->name('labor.security.')->middleware(['auth','auth.session',LaborRequest::class])->group(function(){
 $c=\App\Http\Controllers\LaborSecurityController::class;
 foreach(['users'=>'usuarios','profiles'=>'perfiles','groups'=>'grupos'] as $section=>$path)Route::get($path,[$c,'index'])->defaults('section',$section)->name($section);
 Route::get('usuarios/{user}',[$c,'user'])->whereNumber('user')->name('user');
 Route::get('grupos/{group}',[$c,'group'])->whereNumber('group')->name('group');
 Route::post('revisar',[$c,'preview'])->middleware('throttle:30,1')->name('preview');
 Route::post('confirmar',[$c,'confirm'])->middleware('throttle:20,1')->name('confirm');
});
