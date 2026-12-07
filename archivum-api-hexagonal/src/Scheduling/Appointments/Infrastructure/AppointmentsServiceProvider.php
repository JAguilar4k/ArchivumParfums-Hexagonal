<?php

declare(strict_types=1);

namespace Src\Scheduling\Appointments\Infrastructure;

use Illuminate\Support\ServiceProvider;
use Src\Scheduling\Appointments\Application\Contracts\AppointmentCustomers;
use Src\Scheduling\Appointments\Application\Contracts\AppointmentEvents;
use Src\Scheduling\Appointments\Application\Contracts\AppointmentReminders;
use Src\Scheduling\Appointments\Application\Contracts\BookingAgenda;
use Src\Scheduling\Appointments\Application\Contracts\BookingCatalog;
use Src\Scheduling\Appointments\Application\Contracts\CustomerAppointments;
use Src\Scheduling\Appointments\Domain\Contracts\AppointmentRepository;
use Src\Scheduling\Appointments\Domain\Contracts\TestablePerfumes;
use Src\Scheduling\Appointments\Infrastructure\Accounts\AccountsAppointmentCustomers;
use Src\Scheduling\Appointments\Infrastructure\Catalog\CatalogBookingCatalog;
use Src\Scheduling\Appointments\Infrastructure\Events\LaravelAppointmentEvents;
use Src\Scheduling\Appointments\Infrastructure\Persistence\Queries\EloquentBookingAgenda;
use Src\Scheduling\Appointments\Infrastructure\Persistence\Queries\PostgresCustomerAppointments;
use Src\Scheduling\Appointments\Infrastructure\Persistence\Queries\PostgresTestablePerfumes;
use Src\Scheduling\Appointments\Infrastructure\Persistence\Repositories\EloquentAppointmentRepository;
use Src\Scheduling\Appointments\Infrastructure\Persistence\Repositories\PostgresAppointmentReminders;
use Src\Shared\Domain\Contracts\AppointmentReminderDelivery;

final class AppointmentsServiceProvider extends ServiceProvider
{
    /** @var array<class-string,class-string> */
    public array $bindings = [
        AppointmentRepository::class => EloquentAppointmentRepository::class,
        AppointmentReminders::class => PostgresAppointmentReminders::class,
        AppointmentReminderDelivery::class => PostgresAppointmentReminders::class,
        BookingCatalog::class => CatalogBookingCatalog::class,
        BookingAgenda::class => EloquentBookingAgenda::class,
        AppointmentCustomers::class => AccountsAppointmentCustomers::class,
        AppointmentEvents::class => LaravelAppointmentEvents::class,
        CustomerAppointments::class => PostgresCustomerAppointments::class,
        TestablePerfumes::class => PostgresTestablePerfumes::class,
    ];
}
