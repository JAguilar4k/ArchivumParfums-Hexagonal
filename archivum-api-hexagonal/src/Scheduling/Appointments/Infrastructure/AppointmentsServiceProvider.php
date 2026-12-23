<?php

declare(strict_types=1);

namespace Src\Scheduling\Appointments\Infrastructure;

use Illuminate\Broadcasting\BroadcastManager;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Src\Scheduling\Appointments\Application\Contracts\AppointmentCustomers;
use Src\Scheduling\Appointments\Application\Contracts\AppointmentEvents;
use Src\Scheduling\Appointments\Application\Contracts\AppointmentReminders;
use Src\Scheduling\Appointments\Application\Contracts\AttendanceMembers;
use Src\Scheduling\Appointments\Application\Contracts\BookingAgenda;
use Src\Scheduling\Appointments\Application\Contracts\BookingCatalog;
use Src\Scheduling\Appointments\Application\Contracts\CustomerAppointments;
use Src\Scheduling\Appointments\Application\Contracts\StaffAgenda;
use Src\Scheduling\Appointments\Application\Contracts\StaffAgendaMembers;
use Src\Scheduling\Appointments\Domain\Contracts\AppointmentRepository;
use Src\Scheduling\Appointments\Domain\Contracts\TestablePerfumes;
use Src\Scheduling\Appointments\Domain\Entities\Appointment;
use Src\Scheduling\Appointments\Domain\Events\AppointmentChanged;
use Src\Scheduling\Appointments\Infrastructure\Accounts\AccountsAppointmentCustomers;
use Src\Scheduling\Appointments\Infrastructure\Broadcasting\BroadcastAppointmentChange;
use Src\Scheduling\Appointments\Infrastructure\Businesses\BusinessesAttendanceMembers;
use Src\Scheduling\Appointments\Infrastructure\Businesses\BusinessesStaffAgendaMembers;
use Src\Scheduling\Appointments\Infrastructure\Catalog\CatalogBookingCatalog;
use Src\Scheduling\Appointments\Infrastructure\Events\LaravelAppointmentEvents;
use Src\Scheduling\Appointments\Infrastructure\Persistence\Queries\EloquentBookingAgenda;
use Src\Scheduling\Appointments\Infrastructure\Persistence\Queries\PostgresCustomerAppointments;
use Src\Scheduling\Appointments\Infrastructure\Persistence\Queries\PostgresStaffAgenda;
use Src\Scheduling\Appointments\Infrastructure\Persistence\Queries\PostgresTestablePerfumes;
use Src\Scheduling\Appointments\Infrastructure\Persistence\Repositories\EloquentAppointmentRepository;
use Src\Scheduling\Appointments\Infrastructure\Persistence\Repositories\PostgresAppointmentReminders;
use Src\Scheduling\Appointments\Infrastructure\Policies\AppointmentPolicy;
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
        StaffAgenda::class => PostgresStaffAgenda::class,
        StaffAgendaMembers::class => BusinessesStaffAgendaMembers::class,
        AttendanceMembers::class => BusinessesAttendanceMembers::class,
    ];

    /**
     * Let AppointmentPolicy decide who reaches an appointment (#104), register the channels of the live agenda and
     * send it each change of an appointment (R47).
     */
    public function boot(): void
    {
        Gate::policy(Appointment::class, AppointmentPolicy::class);

        // Only when something broadcasts, so a command or a request that never does needs no credentials of Reverb.
        $this->callAfterResolving(BroadcastManager::class, function (): void {
            require base_path('routes/channels.php');
        });

        Event::listen(AppointmentChanged::class, BroadcastAppointmentChange::class);
    }
}
