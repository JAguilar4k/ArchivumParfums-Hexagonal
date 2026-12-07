<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Src\Purchasing\Suppliers\Infrastructure\Http\Controllers\SupplierController;

Route::prefix('panel/proveedores')
    ->middleware(['auth:sanctum', 'abilities:catalog:manage', 'business:staff'])
    ->where(['proveedor' => '[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}'])
    ->name('purchasing.suppliers.')
    ->controller(SupplierController::class)
    ->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::get('/{proveedor}', 'show')->name('show');
        Route::patch('/{proveedor}', 'update')->name('update');
    });
