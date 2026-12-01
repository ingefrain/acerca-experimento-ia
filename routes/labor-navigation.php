<?php
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\{LaborNavigationController as N,LocalAcceptanceController as A};
Route::middleware(['auth','auth.session',\App\Http\Middleware\LaborRequest::class])->group(function(){
 Route::get('asistencia/{org}/equipo/{section}',[N::class,'open'])->whereNumber('org')->whereIn('section',['employees','employers','access'])->name('labor.navigation.open');
 Route::get('asistencia',[N::class,'index'])->name('labor.navigation');Route::post('asistencia/organizacion',[N::class,'select'])->name('labor.navigation.select');
 Route::get('evaluacion-local/codigo-disponible',[A::class,'codeAvailability'])->name('labor.acceptance.code');
 Route::get('evaluacion-local/{org}',[A::class,'show'])->whereNumber('org')->name('labor.acceptance.show');
 Route::get('evaluacion-local',[A::class,'index'])->name('labor.acceptance');Route::post('evaluacion-local/organizaciones',[A::class,'create'])->middleware('throttle:10,1')->name('labor.acceptance.create');Route::post('evaluacion-local/{org}/habilitar',[A::class,'enable'])->whereNumber('org')->middleware('throttle:10,1')->name('labor.acceptance.enable');Route::post('evaluacion-local/{org}/responsable',[A::class,'responsible'])->whereNumber('org')->middleware('throttle:10,1')->name('labor.acceptance.responsible');
});
