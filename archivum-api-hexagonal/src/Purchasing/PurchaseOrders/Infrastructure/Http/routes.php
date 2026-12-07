<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Src\Purchasing\PurchaseOrders\Infrastructure\Http\Controllers\PurchaseOrderController;

Route::prefix('panel/ordenes-de-compra')
    ->middleware(['auth:sanctum', 'abilities:catalog:manage', 'business:staff'])
    ->where(['orden' => '[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}'])
    ->name('purchasing.purchase-orders.')
    ->controller(PurchaseOrderController::class)
    ->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::get('/{orden}', 'show')->name('show');
        Route::patch('/{orden}', 'update')->name('update');
        Route::post('/{orden}/envio', 'send')->name('send');
        Route::post('/{orden}/pago', 'pay')->name('pay');
        Route::post('/{orden}/recepcion', 'receive')->name('receive');
        Route::post('/{orden}/cancelacion', 'cancel')->name('cancel');
    });
