<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Src\Scheduling\Calendar\Infrastructure\Http\Controllers\CalendarConnectionController;

// Each person connects only their own calendar, whatever they see of the agenda. The use cases wait for Google, so
// they run their own short transactions.
Route::prefix('panel/calendario/conexion')
    ->middleware(['auth:sanctum', 'ability:appointments:view-all,appointments:view-own', 'business:staff,context'])
    ->name('scheduling.calendar.connection.')
    ->controller(CalendarConnectionController::class)
    ->group(function (): void {
        Route::get('/', 'show')->name('show');
        Route::post('/', 'store')->name('store');
        Route::post('/autorizacion', 'authorize')->name('authorize');
        Route::delete('/', 'destroy')->name('destroy');
    });
