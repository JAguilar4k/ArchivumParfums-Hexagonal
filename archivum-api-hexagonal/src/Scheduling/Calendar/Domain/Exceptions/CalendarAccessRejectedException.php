<?php

declare(strict_types=1);

namespace Src\Scheduling\Calendar\Domain\Exceptions;

use Src\Shared\Domain\Exceptions\InvalidValueException;

/** The provider answered that a code or a token does not give access to the calendar. */
final class CalendarAccessRejectedException extends InvalidValueException
{
    public static function create(): self
    {
        return new self('scheduling.calendar.access_rejected');
    }
}
