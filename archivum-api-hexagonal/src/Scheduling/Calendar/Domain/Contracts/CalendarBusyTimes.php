<?php

declare(strict_types=1);

namespace Src\Scheduling\Calendar\Domain\Contracts;

use DateTimeImmutable;
use SensitiveParameter;
use Src\Scheduling\Calendar\Domain\Exceptions\CalendarAccessRejectedException;
use Src\Scheduling\Calendar\Domain\Exceptions\CalendarUnavailableException;
use Src\Scheduling\Calendar\Domain\ValueObjects\BusyTime;

interface CalendarBusyTimes
{
    /**
     * The busy ranges of the calendar between two instants.
     *
     * @return list<BusyTime>
     *
     * @throws CalendarAccessRejectedException when the access token does not work
     * @throws CalendarUnavailableException
     */
    public function between(#[SensitiveParameter] string $accessToken, DateTimeImmutable $from, DateTimeImmutable $until): array;
}
