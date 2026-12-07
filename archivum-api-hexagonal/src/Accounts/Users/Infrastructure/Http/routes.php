<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Src\Accounts\Users\Infrastructure\Http\Controllers\AccountController;
use Src\Accounts\Users\Infrastructure\Http\Controllers\PasswordController;
use Src\Accounts\Users\Infrastructure\Http\Controllers\PasswordResetController;
use Src\Shared\Infrastructure\RateLimitsServiceProvider;

// No authentication: any visitor may open a customer account, within the limit by IP.
Route::post('cuentas', [AccountController::class, 'store'])
    ->middleware('throttle:'.RateLimitsServiceProvider::SIGN_UP)
    ->name('accounts.users.store');

// For the three roles, as GET /cuenta: no ability of a role and no business, because an account belongs to none.
Route::put('cuenta/contrasena', [PasswordController::class, 'update'])
    ->middleware(['auth:sanctum', 'throttle:'.RateLimitsServiceProvider::PASSWORD_CHANGE])
    ->name('accounts.password.update');

// Only a customer deletes their own account: the owner manages the accounts of the staff. The password is proved like a change of it.
Route::delete('cuenta', [AccountController::class, 'destroy'])
    ->middleware(['auth:sanctum', 'abilities:customer:own', 'throttle:'.RateLimitsServiceProvider::PASSWORD_CHANGE])
    ->name('accounts.users.destroy');

Route::get('cuenta/datos', [AccountController::class, 'export'])
    ->middleware(['auth:sanctum', 'abilities:customer:own'])
    ->name('accounts.users.export');

Route::patch('cuenta', [AccountController::class, 'update'])
    ->middleware(['auth:sanctum', 'abilities:customer:own', 'throttle:'.RateLimitsServiceProvider::PASSWORD_CHANGE])
    ->name('accounts.users.update');

Route::prefix('recuperaciones-de-contrasena')
    ->name('accounts.password.reset.')
    ->controller(PasswordResetController::class)
    ->group(function (): void {
        Route::post('/', 'store')->middleware('throttle:'.RateLimitsServiceProvider::PASSWORD_RESET)->name('store');
        Route::post('confirmacion', 'confirm')->middleware('throttle:'.RateLimitsServiceProvider::PASSWORD_RESET_CONFIRMATION)->name('confirm');
    });
