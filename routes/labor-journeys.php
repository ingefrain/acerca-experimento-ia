<?php
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\LaborJourneyController as J;
use App\Http\Middleware\LaborRequest;
Route::prefix('laboral/{org}')->whereNumber('org')->middleware(['auth','auth.session',LaborRequest::class])->group(function(){
 Route::get('jornadas',[J::class,'index'])->name('labor.journeys.index');
 Route::post('jornadas/calcular',[J::class,'calculate'])->middleware('throttle:10,1')->name('labor.journeys.calculate');
 Route::get('jornadas/{result}',[J::class,'show'])->whereNumber('result')->name('labor.journeys.show');
 Route::get('mis-jornadas',[J::class,'index'])->name('labor.journeys.own');
 Route::get('mis-jornadas/{result}',[J::class,'show'])->whereNumber('result')->name('labor.journeys.own.show');
});
