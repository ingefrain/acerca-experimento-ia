<?php
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\LaborScheduleController as S;
use App\Http\Middleware\LaborRequest;
Route::prefix('laboral/{org}')->whereNumber('org')->middleware(['auth','auth.session',LaborRequest::class])->group(function(){
 Route::get('horarios',[S::class,'index'])->name('labor.schedules.index');
 Route::post('horarios/revisar',[S::class,'preview'])->middleware('throttle:20,1')->name('labor.schedules.preview');
 Route::post('horarios',[S::class,'save'])->middleware('throttle:20,1')->name('labor.schedules.save');
 Route::get('mi-horario',[S::class,'own'])->name('labor.schedules.own');
});
Route::get('laboral/{org}/checar/{plate}/estado',[\App\Http\Controllers\LaborAttendanceController::class,'show'])->whereNumber('org')->where('plate','[a-f0-9]{40}')->middleware(LaborRequest::class)->name('labor.schedules.state');
