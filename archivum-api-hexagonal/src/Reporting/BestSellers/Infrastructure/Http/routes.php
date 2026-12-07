<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Src\Reporting\BestSellers\Infrastructure\Http\Controllers\BestSellerController;

Route::get('panel/reportes/mas-vendidos', [BestSellerController::class, 'index'])
    ->middleware(['auth:sanctum', 'abilities:reports:view', 'business:staff'])
    ->name('reporting.best-sellers.index');
