<?php
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\LaborIncidentController as I;
use App\Http\Middleware\LaborRequest;
Route::prefix('laboral/{org}')->whereNumber('org')->middleware(['auth','auth.session',LaborRequest::class])->group(function(){
 Route::get('incidencias',[I::class,'index'])->name('labor.incidents.index');
 Route::get('mis-aclaraciones',[I::class,'index'])->name('labor.incidents.own');
 Route::get('incidencias/{case}',[I::class,'show'])->whereNumber('case')->name('labor.incidents.show');
 Route::post('incidencias',[I::class,'open'])->middleware('throttle:20,1')->name('labor.incidents.open');
 Route::post('incidencias/revisar-hallazgos',[I::class,'collect'])->middleware('throttle:10,1')->name('labor.incidents.collect');
 Route::post('incidencias/{case}/proponer',[I::class,'propose'])->whereNumber('case')->middleware('throttle:20,1')->name('labor.incidents.propose');
 Route::post('incidencias/{case}/observacion',[I::class,'note'])->whereNumber('case')->middleware('throttle:20,1')->name('labor.incidents.note');
 Route::post('ajustes/{proposal}/resolver',[I::class,'decide'])->whereNumber('proposal')->middleware('throttle:10,1')->name('labor.incidents.decide');
 Route::post('resoluciones/{decision}/corregir-estado',[I::class,'correct'])->whereNumber('decision')->middleware('throttle:10,1')->name('labor.incidents.correct');
});
