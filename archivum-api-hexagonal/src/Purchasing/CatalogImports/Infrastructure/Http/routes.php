<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Src\Purchasing\CatalogImports\Infrastructure\Http\Controllers\CatalogImportController;

Route::prefix('panel/importaciones')
    ->middleware(['auth:sanctum', 'abilities:catalog:manage', 'business:staff'])
    ->where(['importacion' => '[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}'])
    ->name('purchasing.catalog-imports.')
    ->controller(CatalogImportController::class)
    ->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::get('/{importacion}', 'show')->name('show');
        Route::post('/{importacion}/confirmacion', 'confirm')->name('confirm');
    });
