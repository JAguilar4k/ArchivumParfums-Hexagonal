<?php

declare(strict_types=1);

namespace Src\Scheduling\Calendar\Infrastructure;

use Illuminate\Support\ServiceProvider;
use Src\Scheduling\Calendar\Application\Contracts\AuthorizationStates;
use Src\Scheduling\Calendar\Application\Contracts\CalendarMembers;
use Src\Scheduling\Calendar\Domain\Contracts\CalendarAuthorization;
use Src\Scheduling\Calendar\Domain\Contracts\CalendarConnectionRepository;
use Src\Scheduling\Calendar\Infrastructure\Businesses\BusinessesCalendarMembers;
use Src\Scheduling\Calendar\Infrastructure\Google\GoogleCalendarAuthorization;
use Src\Scheduling\Calendar\Infrastructure\Persistence\Repositories\EloquentCalendarConnectionRepository;
use Src\Scheduling\Calendar\Infrastructure\Security\CachedAuthorizationStates;

final class CalendarServiceProvider extends ServiceProvider
{
    /** @var array<class-string, class-string> */
    public array $bindings = [
        AuthorizationStates::class => CachedAuthorizationStates::class,
        CalendarMembers::class => BusinessesCalendarMembers::class,
        CalendarConnectionRepository::class => EloquentCalendarConnectionRepository::class,
    ];

    public function register(): void
    {
        $this->app->bind(CalendarAuthorization::class, fn (): CalendarAuthorization => new GoogleCalendarAuthorization(
            trim((string) config('archivum.google_calendar.client_id')),
            trim((string) config('archivum.google_calendar.client_secret')),
            trim((string) config('archivum.google_calendar.redirect_uri')),
        ));
    }
}
