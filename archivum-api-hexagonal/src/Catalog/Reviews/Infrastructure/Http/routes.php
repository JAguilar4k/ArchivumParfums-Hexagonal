<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Src\Catalog\Reviews\Infrastructure\Http\Controllers\CustomerReviewController;
use Src\Catalog\Reviews\Infrastructure\Http\Controllers\PanelReviewSummaryController;
use Src\Sales\Orders\Infrastructure\Http\Middleware\AuthorizeOrder;
use Src\Scheduling\Appointments\Infrastructure\Http\Middleware\AuthorizeAppointment;

Route::middleware(['auth:sanctum', 'abilities:customer:own', 'business:account'])->name('catalog.reviews.')
    ->controller(CustomerReviewController::class)->group(function (): void {
        Route::post('cuenta/citas/{cita}/resenas', 'storeForAppointment')->whereUuid('cita')
            ->middleware(AuthorizeAppointment::class.':view')->name('appointments.store');
        Route::post('cuenta/pedidos/{pedido}/resenas', 'storeForOrder')->whereUuid('pedido')
            ->middleware(AuthorizeOrder::class.':view')->name('orders.store');
    });

Route::get('panel/perfumes/{perfume}/resumen-resenas', [PanelReviewSummaryController::class, 'show'])->whereUuid('perfume')
    ->middleware(['auth:sanctum', 'abilities:catalog:manage', 'business:staff'])->name('catalog.reviews.summary.show');
