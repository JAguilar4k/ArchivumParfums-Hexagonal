<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Src\Notifications\CustomerNotices\Infrastructure\Http\Controllers\CustomerNoticeController;

Route::prefix('cuenta/avisos')->middleware(['auth:sanctum', 'abilities:customer:own'])
    ->name('notifications.customer.notices.')
    ->controller(CustomerNoticeController::class)
    ->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::post('/lectura', 'markAllAsRead')->name('read-all');
        Route::post('/{aviso}/lectura', 'markAsRead')->whereUuid('aviso')->middleware('business:account')->name('read');
    });
