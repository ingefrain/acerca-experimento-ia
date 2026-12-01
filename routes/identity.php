<?php

use App\Http\Controllers\IdentityController;
use App\Http\Controllers\Admin\EmployeeInvitationController;
use App\Http\Middleware\IdentityBoundary;
use Illuminate\Support\Facades\Route;

Route::middleware([IdentityBoundary::class,'throttle:identity-page'])->name('identity.')->group(function () {
    Route::get('/incorporacion/continuar',[IdentityController::class,'resume'])->middleware(['auth','auth.session'])->name('invitation.resume');
    Route::get('/incorporacion/{token}',[IdentityController::class,'invitation'])->name('invitation.show');
    Route::post('/incorporacion/{token}/iniciar-sesion',[IdentityController::class,'invitationLogin'])->middleware('throttle:5,1')->name('invitation.login');
    Route::post('/incorporacion/{token}/aceptar',[IdentityController::class,'accept'])->middleware('throttle:5,1')->name('invitation.accept');
    Route::get('/recuperar-acceso',[IdentityController::class,'recovery'])->name('recover');
    Route::post('/recuperar-acceso/correo',[IdentityController::class,'recoveryEmail'])->middleware('throttle:password-recovery')->name('recover.email');
    Route::post('/recuperar-acceso/codigo',[IdentityController::class,'recoveryCode'])->middleware('throttle:5,1')->name('recover.code');
    Route::get('/identidad/confirmar/{token}',[IdentityController::class,'challenge'])->name('challenge.show');
    Route::post('/identidad/confirmar/{token}',[IdentityController::class,'consumeChallenge'])->middleware('throttle:5,1')->name('challenge.consume');
    Route::get('/recuperar-acceso/caso/{case}',[IdentityController::class,'proofForm'])->whereNumber('case')->name('case.show');
    Route::post('/recuperar-acceso/caso/{case}',[IdentityController::class,'prove'])->whereNumber('case')->middleware('throttle:5,1')->name('case.prove');
    Route::middleware(['auth','auth.session'])->group(function () {
        Route::get('/mi-espacio/cuenta/contacto',[IdentityController::class,'account'])->name('account');
        Route::put('/mi-espacio/cuenta/contacto',[IdentityController::class,'contact'])->middleware('throttle:5,1')->name('contact.update');
        Route::put('/mi-espacio/cuenta/identidad',[IdentityController::class,'username'])->middleware('throttle:5,1')->name('username');
        Route::post('/mi-espacio/cuenta/verificar-correo',[IdentityController::class,'email'])->middleware('throttle:5,1')->name('email.request');
        Route::post('/mi-espacio/cuenta/codigos-recuperacion',[IdentityController::class,'codes'])->middleware('throttle:5,1')->name('codes');
        Route::put('/mi-cuenta/password',[IdentityController::class,'password'])->middleware('throttle:5,1')->name('password');
        Route::get('/soporte/identidad/recuperaciones',[IdentityController::class,'reviews'])->name('reviews');
        Route::post('/soporte/identidad/recuperaciones/{case}',[IdentityController::class,'review'])->whereNumber('case')->middleware('throttle:5,1')->name('review');
        Route::post('/soporte/identidad/recuperaciones/{case}/revocar',[IdentityController::class,'revokeReview'])->whereNumber('case')->middleware('throttle:5,1')->name('review-revoke');
    });
});

Route::prefix('admin/employee-access')->name('admin.employee-access.')->middleware(['auth','auth.session','organization.context','admin.authorize',IdentityBoundary::class])->group(function () {
    Route::get('invitaciones',[EmployeeInvitationController::class,'index'])->name('invitations');
    Route::post('invitaciones',[EmployeeInvitationController::class,'invite'])->middleware('throttle:10,1')->name('invite');
    Route::post('invitaciones/{invitation}/revocar',[EmployeeInvitationController::class,'revoke'])->whereNumber('invitation')->middleware('throttle:10,1')->name('invitation-revoke');
    Route::post('codigo-empresa',[EmployeeInvitationController::class,'company'])->middleware('throttle:5,1')->name('company');
    Route::post('recuperaciones',[EmployeeInvitationController::class,'recover'])->middleware('throttle:5,1')->name('recovery');
    Route::post('recuperaciones/{case}/revocar',[EmployeeInvitationController::class,'revokeRecovery'])->whereNumber('case')->middleware('throttle:5,1')->name('recovery-revoke');
});
