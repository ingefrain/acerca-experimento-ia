<?php

use App\Http\Controllers\LaborController;
use Illuminate\Support\Facades\Route;

Route::prefix('admin/labor')->name('admin.labor.')->middleware(['auth','auth.session','organization.context','admin.authorize'])->group(function () {
    Route::get('/',[LaborController::class,'index'])->name('index');
    Route::get('employers',[LaborController::class,'employers'])->name('employers');
    Route::get('employers/{target}',[LaborController::class,'employer'])->whereNumber('target')->name('employer');
    Route::get('employees',[LaborController::class,'index'])->name('employees');
    Route::get('employees/{target}',[LaborController::class,'employee'])->whereNumber('target')->name('employee');
    Route::get('employees/{target}/history',[LaborController::class,'history'])->whereNumber('target')->name('history');
    foreach([
        'employer.create'=>['post','employers'], 'employer.identity'=>['post','employers/{target}/identity-versions'],
        'employer.state'=>['patch','employers/{target}/state'], 'employee.create'=>['post','employees'],
        'employee.edit'=>['patch','employees/{target}'], 'employment.create'=>['post','employees/{target}/employments'],
        'employment.end'=>['post','employments/{target}/end'], 'employment.cancel'=>['post','employments/{target}/cancel'],
        'employment.dates'=>['patch','employments/{target}/dates'], 'employment.rehire'=>['post','employments/{target}/rehire'],
        'employment.transfer'=>['post','employments/{target}/employer-transfer'],
        'account.propose'=>['post','employees/{target}/account-links'], 'account.revoke'=>['post','account-links/{target}/revoke'],
    ] as $op=>[$method,$path]) Route::$method($path,[LaborController::class,'mutate'])->whereNumber('target')->defaults('operation',$op)->middleware('throttle:10,1')->name('command.'.$op);
});
Route::prefix('mi-espacio/expediente')->middleware(['auth','auth.session',\App\Http\Middleware\EmployeePersonalContext::class])->group(function () {
    Route::get('/',[LaborController::class,'personal'])->name('employee.labor');
    foreach(['accept','reject','revoke'] as $op) Route::post('asociaciones/{target}/'.$op,[LaborController::class,'ownMutate'])
        ->whereNumber('target')->defaults('operation','own.'.$op)->middleware('throttle:5,1')->name('employee.labor.'.$op);
});
