<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Src\Scheduling\Appointments\Infrastructure\Http\Controllers\AgendaChannelController;
use Src\Scheduling\Appointments\Infrastructure\Http\Controllers\CustomerAppointmentController;
use Src\Scheduling\Appointments\Infrastructure\Http\Controllers\PanelAppointmentController;
use Src\Scheduling\Appointments\Infrastructure\Http\Middleware\AuthorizeAppointment;

// Only the customer of the session books, and only in the store of the address: business:route resolves it, pins the
// transaction for the row-level policies and the abuse of another store never reaches its rows.
Route::post('tiendas/{tienda}/citas', [CustomerAppointmentController::class, 'store'])
    ->middleware(['auth:sanctum', 'abilities:customer:own', 'business:route'])
    ->name('scheduling.customer.appointments.store');

// The customer reads only its own appointments: the listing walks the businesses where the account is a customer and
// the detail resolves the store of that appointment from the session, never from an identity the browser sends.
Route::prefix('cuenta/citas')->middleware(['auth:sanctum', 'abilities:customer:own'])
    ->name('scheduling.customer.appointments.')
    ->controller(CustomerAppointmentController::class)
    ->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::get('/{cita}', 'show')->whereUuid('cita')->middleware(['business:account', AuthorizeAppointment::class.':view'])->name('show');
        Route::patch('/{cita}', 'reschedule')->whereUuid('cita')->middleware(['business:account', AuthorizeAppointment::class.':change'])->name('reschedule');
        Route::post('/{cita}/cancelacion', 'cancel')->whereUuid('cita')->middleware(['business:account', AuthorizeAppointment::class.':change'])->name('cancel');
    });

// Echo asks here for private channels of the live agenda (R47). Each channel also checks its scope.
Route::post('panel/canales/autorizacion', [AgendaChannelController::class, 'authorize'])
    ->middleware(['auth:sanctum', 'ability:appointments:view-all,appointments:view-own', 'business:staff'])
    ->name('scheduling.business.agenda-channels.authorize');

// The panel reads the agenda of its own store with either agenda viewing permission.
Route::get('panel/citas', [PanelAppointmentController::class, 'index'])
    ->middleware(['auth:sanctum', 'ability:appointments:view-all,appointments:view-own', 'business:staff'])
    ->name('scheduling.business.appointments.index');

// The panel marks attendance for assigned appointments or for the whole store with appointments:view-all.
Route::post('panel/citas/{cita}/asistencia', [PanelAppointmentController::class, 'attendance'])
    ->whereUuid('cita')
    ->middleware(['auth:sanctum', 'abilities:appointments:attendance', 'business:staff', AuthorizeAppointment::class.':attend'])
    ->name('scheduling.business.appointments.attendance');

// The panel books for a customer of the store of the session.
Route::post('panel/citas', [PanelAppointmentController::class, 'store'])
    ->middleware(['auth:sanctum', 'abilities:appointments:book-for-customer', 'business:staff'])
    ->name('scheduling.business.appointments.store');

// The same booking permission covers moving and cancelling appointments of the store of the session.
Route::prefix('panel/citas')->middleware(['auth:sanctum', 'abilities:appointments:book-for-customer', 'business:staff'])
    ->name('scheduling.business.appointments.')
    ->controller(PanelAppointmentController::class)
    ->group(function (): void {
        Route::patch('/{cita}', 'reschedule')->whereUuid('cita')->middleware(AuthorizeAppointment::class.':change')->name('reschedule');
        Route::post('/{cita}/cancelacion', 'cancel')->whereUuid('cita')->middleware(AuthorizeAppointment::class.':change')->name('cancel');
    });
