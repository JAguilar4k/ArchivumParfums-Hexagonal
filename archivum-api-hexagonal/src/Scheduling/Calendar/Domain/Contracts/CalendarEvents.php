<?php

declare(strict_types=1);

namespace Src\Scheduling\Calendar\Domain\Contracts;

use SensitiveParameter;
use Src\Scheduling\Calendar\Domain\Exceptions\CalendarAccessRejectedException;
use Src\Scheduling\Calendar\Domain\Exceptions\CalendarUnavailableException;
use Src\Scheduling\Calendar\Domain\ValueObjects\CalendarEvent;

interface CalendarEvents
{
    /**
     * Leave the event in the calendar as given: create it, or change the one with its identity.
     *
     * @throws CalendarAccessRejectedException when the access token does not work
     * @throws CalendarUnavailableException
     */
    public function put(#[SensitiveParameter] string $accessToken, CalendarEvent $event): void;

    /**
     * Delete the event; one that is no longer there counts as deleted.
     *
     * @throws CalendarAccessRejectedException when the access token does not work
     * @throws CalendarUnavailableException
     */
    public function delete(#[SensitiveParameter] string $accessToken, string $eventId): void;
}
