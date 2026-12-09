<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Src\Businesses\Members\Infrastructure\Http\Controllers\MemberController;
use Src\Businesses\Members\Infrastructure\Http\Middleware\RequireStaffOwner;

Route::prefix('panel/personal')
    ->middleware(['auth:sanctum', 'abilities:staff:manage', 'business:staff', RequireStaffOwner::class])
    ->name('businesses.members.')
    ->controller(MemberController::class)
    ->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::get('/{persona}', 'show')->whereUuid('persona')->name('show');
        Route::patch('/{persona}', 'update')->whereUuid('persona')->name('update');
    });
