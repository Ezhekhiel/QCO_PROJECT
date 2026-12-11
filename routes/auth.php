<?php

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\ConfirmablePasswordController;
use App\Http\Controllers\Auth\EmailVerificationNotificationController;
use App\Http\Controllers\Auth\EmailVerificationPromptController;
use App\Http\Controllers\Auth\NewPasswordController;
use App\Http\Controllers\Auth\PasswordController;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Http\Controllers\Auth\RegisteredUserController;
use App\Http\Controllers\Auth\VerifyEmailController;
use App\Http\Controllers\departmentController;
use App\Http\Controllers\rolesController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {



    Route::get('login', [AuthenticatedSessionController::class, 'create'])
        ->name('login');

    Route::post('login', [AuthenticatedSessionController::class, 'store']);

    Route::get('forgot-password', [PasswordResetLinkController::class, 'create'])
        ->name('password.request');

    Route::post('forgot-password', [PasswordResetLinkController::class, 'store'])
        ->name('password.email');

    Route::get('reset-password-otp', [NewPasswordController::class, 'createOtp'])
        ->name('password.reset.otp');

    Route::post('reset-password-otp', [NewPasswordController::class, 'storeOtp'])
        ->name('password.store.otp');

    Route::get('reset-password/{token}', [NewPasswordController::class, 'create'])
        ->name('password.reset');

    Route::post('reset-password', [NewPasswordController::class, 'store'])
        ->name('password.store');
});
Route::middleware('auth')->group(function () {
    Route::get('/departments', [departmentController::class, 'index']);
    Route::get('/departments/main', [departmentController::class, 'main'])->name('departments.main');
    Route::POST('/departments', [departmentController::class, 'import_department'])->name('departments.import');
    Route::get('/departments/{id}/edit', [departmentController::class, 'edit'])->name('departments.edit');
    Route::put('/departments/{id}', [departmentController::class, 'update'])->name('departments.update');
    Route::delete('/departments/{id}', [departmentController::class, 'destroy'])->name('departments.destroy');

    Route::middleware('nik:187225')->group(function () {
        Route::get('roles', [rolesController::class, 'index'])->name('roles');
        Route::post('roles', [rolesController::class, 'store'])->name('roles.store');
        Route::get('roles/main', [rolesController::class, 'main'])->name('roles.main');
        Route::delete('roles/{id}', [rolesController::class, 'destroy'])->name('roles.destroy');
        Route::get('/roles/{id}/edit', [rolesController::class, 'edit'])->name('roles.edit');
        Route::put('/roles/{id}', [rolesController::class, 'update'])->name('roles.update');
        Route::put('/users/{id}/role', [RegisteredUserController::class, 'updateRole'])->name('users.role.update');
    });

    Route::get('register', [RegisteredUserController::class, 'create']);
    Route::get('register/main', [RegisteredUserController::class, 'main'])->name('register.main');
    Route::post('register', [RegisteredUserController::class, 'store'])->name('register');
    Route::delete('/users/{id}', [RegisteredUserController::class, 'destroy'])->name('users.destroy');

    Route::get('/get-roles-by-department', [RegisteredUserController::class, 'getRolesByDepartment']);

    Route::get('verify-email', EmailVerificationPromptController::class)
        ->name('verification.notice');

    Route::get('verify-email/{id}/{hash}', VerifyEmailController::class)
        ->middleware(['signed', 'throttle:6,1'])
        ->name('verification.verify');

    Route::post('email/verification-notification', [EmailVerificationNotificationController::class, 'store'])
        ->middleware('throttle:6,1')
        ->name('verification.send');

    Route::get('confirm-password', [ConfirmablePasswordController::class, 'show'])
        ->name('password.confirm');

    Route::post('confirm-password', [ConfirmablePasswordController::class, 'store']);

    Route::put('password', [PasswordController::class, 'update'])->name('password.update');

    Route::post('logout', [AuthenticatedSessionController::class, 'destroy'])
        ->name('logout');
});
