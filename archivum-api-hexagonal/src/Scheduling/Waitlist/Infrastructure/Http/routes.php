<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Src\Scheduling\Waitlist\Infrastructure\Http\Controllers\CustomerWaitlistController;

Route::post('tiendas/{tienda}/lista-de-espera', [CustomerWaitlistController::class, 'store'])
    ->middleware(['auth:sanctum', 'abilities:customer:own', 'business:route'])
    ->name('scheduling.customer.waitlist.store');

Route::prefix('cuenta/lista-de-espera')->middleware(['auth:sanctum', 'abilities:customer:own'])
    ->name('scheduling.customer.waitlist.')
    ->controller(CustomerWaitlistController::class)
    ->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::post('/{entrada}/aceptacion', 'accept')->whereUuid('entrada')->middleware('business:account')->name('accept');
        Route::delete('/{entrada}', 'destroy')->whereUuid('entrada')->middleware('business:account')->name('destroy');
    });
