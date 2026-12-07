<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Src\Reporting\Revenue\Infrastructure\Http\Controllers\RevenueController;

Route::get('panel/reportes/ingresos', [RevenueController::class, 'show'])
    ->middleware(['auth:sanctum', 'abilities:reports:view', 'business:staff'])
    ->name('reporting.revenue.show');
