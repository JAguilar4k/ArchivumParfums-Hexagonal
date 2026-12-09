<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Src\Businesses\Members\Infrastructure\Http\Middleware\RequireStaffOwner;
use Src\Businesses\Roles\Infrastructure\Http\Controllers\RoleController;

Route::prefix('panel')
    ->middleware(['auth:sanctum', 'abilities:staff:manage', 'business:staff', RequireStaffOwner::class])
    ->name('businesses.roles.')
    ->controller(RoleController::class)
    ->group(function (): void {
        Route::get('permisos', 'permissions')->name('permissions');
        Route::get('roles', 'index')->name('index');
        Route::post('roles', 'store')->name('store');
        Route::get('roles/{rol}', 'show')->whereUuid('rol')->name('show');
        Route::patch('roles/{rol}', 'update')->whereUuid('rol')->name('update');
        Route::delete('roles/{rol}', 'destroy')->whereUuid('rol')->name('destroy');
    });
