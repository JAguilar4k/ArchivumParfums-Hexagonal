<?php

declare(strict_types=1);

namespace Src\Scheduling\Calendar\Infrastructure;

use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Src\Scheduling\Appointments\Domain\Events\AppointmentChanged;
use Src\Scheduling\Calendar\Application\Contracts\AuthorizationStates;
use Src\Scheduling\Calendar\Application\Contracts\BusyTimesRefresh;
use Src\Scheduling\Calendar\Application\Contracts\CalendarAppointments;
use Src\Scheduling\Calendar\Application\Contracts\CalendarBlocks;
use Src\Scheduling\Calendar\Application\Contracts\CalendarMembers;
use Src\Scheduling\Calendar\Domain\Contracts\CalendarAuthorization;
use Src\Scheduling\Calendar\Domain\Contracts\CalendarBusyTimes;
use Src\Scheduling\Calendar\Domain\Contracts\CalendarConnectionRepository;
use Src\Scheduling\Calendar\Domain\Contracts\CalendarEvents;
use Src\Scheduling\Calendar\Infrastructure\Appointments\AppointmentsCalendarAppointments;
use Src\Scheduling\Calendar\Infrastructure\Businesses\BusinessesCalendarMembers;
use Src\Scheduling\Calendar\Infrastructure\Google\GoogleCalendarAuthorization;
use Src\Scheduling\Calendar\Infrastructure\Google\GoogleCalendarBusyTimes;
use Src\Scheduling\Calendar\Infrastructure\Google\GoogleCalendarEvents;
use Src\Scheduling\Calendar\Infrastructure\Persistence\Repositories\EloquentCalendarConnectionRepository;
use Src\Scheduling\Calendar\Infrastructure\Queue\QueueAppointmentEventSync;
use Src\Scheduling\Calendar\Infrastructure\Queue\QueuedBusyTimesRefresh;
use Src\Scheduling\Calendar\Infrastructure\ScheduleBlocks\ScheduleBlocksCalendarBlocks;
use Src\Scheduling\Calendar\Infrastructure\Security\CachedAuthorizationStates;

final class CalendarServiceProvider extends ServiceProvider
{
    /** @var array<class-string, class-string> */
    public array $bindings = [
        AuthorizationStates::class => CachedAuthorizationStates::class,
        CalendarMembers::class => BusinessesCalendarMembers::class,
        CalendarConnectionRepository::class => EloquentCalendarConnectionRepository::class,
        CalendarAppointments::class => AppointmentsCalendarAppointments::class,
        CalendarEvents::class => GoogleCalendarEvents::class,
        CalendarBusyTimes::class => GoogleCalendarBusyTimes::class,
        CalendarBlocks::class => ScheduleBlocksCalendarBlocks::class,
        BusyTimesRefresh::class => QueuedBusyTimesRefresh::class,
    ];

    public function boot(): void
    {
        Event::listen(AppointmentChanged::class, QueueAppointmentEventSync::class);
    }

    public function register(): void
    {
        $this->app->bind(CalendarAuthorization::class, fn (): CalendarAuthorization => new GoogleCalendarAuthorization(
            trim((string) config('archivum.google_calendar.client_id')),
            trim((string) config('archivum.google_calendar.client_secret')),
            trim((string) config('archivum.google_calendar.redirect_uri')),
        ));
    }
}
