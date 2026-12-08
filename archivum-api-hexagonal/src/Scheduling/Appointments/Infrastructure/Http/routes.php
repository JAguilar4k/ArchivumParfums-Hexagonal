<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Src\Scheduling\Appointments\Infrastructure\Http\Controllers\AgendaChannelController;
use Src\Scheduling\Appointments\Infrastructure\Http\Controllers\CustomerAppointmentController;
use Src\Scheduling\Appointments\Infrastructure\Http\Controllers\PanelAppointmentController;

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
        Route::get('/{cita}', 'show')->whereUuid('cita')->middleware('business:account')->name('show');
        Route::patch('/{cita}', 'reschedule')->whereUuid('cita')->middleware('business:account')->name('reschedule');
        Route::post('/{cita}/cancelacion', 'cancel')->whereUuid('cita')->middleware('business:account')->name('cancel');
    });

// Echo asks here for the private channels of the live agenda (R47): an owner reads every appointment of the store and a
// collaborator their own, and each class of routes/channels.php says which channel belongs to whom.
Route::post('panel/canales/autorizacion', [AgendaChannelController::class, 'authorize'])
    ->middleware(['auth:sanctum', 'ability:appointments:view-all,appointments:view-own', 'business:staff'])
    ->name('scheduling.business.agenda-channels.authorize');

// The panel reads the agenda of its own store: the owner sees every person of the staff and a collaborator only its
// own, so the route accepts either ability of the matrix of #102 and business:staff pins the transaction to the store.
Route::get('panel/citas', [PanelAppointmentController::class, 'index'])
    ->middleware(['auth:sanctum', 'ability:appointments:view-all,appointments:view-own', 'business:staff'])
    ->name('scheduling.business.appointments.index');

// The panel marks the attendance of a confirmed appointment: the owner of any appointment of its store and the staff
// of the ones it attends, with the ability the matrix of #102 gives to both and the store pinned by business:staff.
Route::post('panel/citas/{cita}/asistencia', [PanelAppointmentController::class, 'attendance'])
    ->whereUuid('cita')
    ->middleware(['auth:sanctum', 'abilities:appointments:attendance', 'business:staff'])
    ->name('scheduling.business.appointments.attendance');

// The panel books for a customer of its own store: the ability of the owner of the matrix of #102 keeps a collaborator
// and a customer out, and business:staff pins the transaction to the store of the session.
Route::post('panel/citas', [PanelAppointmentController::class, 'store'])
    ->middleware(['auth:sanctum', 'abilities:appointments:book-for-customer', 'business:staff'])
    ->name('scheduling.business.appointments.store');

// The panel moves and cancels the appointments of its own store with appointments:book-for-customer, the ability the
// matrix of section 9 gives to book, move or cancel for a customer: only the owner has it, so a collaborator gets a
// 403, and business:staff pins the transaction to the store of the session, so another store is a 404.
Route::prefix('panel/citas')->middleware(['auth:sanctum', 'abilities:appointments:book-for-customer', 'business:staff'])
    ->name('scheduling.business.appointments.')
    ->controller(PanelAppointmentController::class)
    ->group(function (): void {
        Route::patch('/{cita}', 'reschedule')->whereUuid('cita')->name('reschedule');
        Route::post('/{cita}/cancelacion', 'cancel')->whereUuid('cita')->name('cancel');
    });
